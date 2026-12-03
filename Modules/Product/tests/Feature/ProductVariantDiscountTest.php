<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\PosProductDiscountApiController;
use Modules\Pos\Services\PosCatalogService;
use Modules\Pos\Services\PosProductSyncService;
use Modules\Pos\Services\SaleService;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductDiscount;
use Modules\Product\Models\SaleCampaign;
use Modules\Product\Services\ProductAttributeService;
use Modules\Product\Services\ProductStockLayerService;
use Modules\Product\Services\ProductVariantService;

// Phase 2: a discount / campaign on a main product applies to every variant.
// Only the tables these features touch (the full migration set has MySQL-only
// statements that SQLite can't run).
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

function vdBusiness(): Business
{
    $userId = DB::table('users')->insertGetId([
        'name' => 'Owner', 'email' => 'owner'.uniqid().'@example.test', 'password' => 'x',
    ]);
    $id = DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Shop', 'category' => 'retail']);
    $business = Business::findOrFail($id);
    $business->setSetting(ProductVariantService::SETTING_KEY, true);

    return $business;
}

function vdProduct(Business $business, array $attrs = []): Product
{
    return Product::forceCreate(array_merge([
        'business_id' => $business->id, 'name' => 'Polo T-Shirt', 'sku' => '123',
        'unit_price' => 1000, 'stock_quantity' => 0, 'is_active' => true,
    ], $attrs));
}

/** Polo T-Shirt with Red (1000, 5 in stock) and Blue (2000, 5 in stock). */
function vdPolo(Business $business): array
{
    $color = app(ProductAttributeService::class)->create($business, [
        'name' => 'Color', 'values' => [['name' => 'Red'], ['name' => 'Blue']],
    ]);
    $polo = vdProduct($business);
    app(ProductVariantService::class)->sync($business, $polo, [$color->id], [
        ['value_ids' => [$color->values->firstWhere('name', 'Red')->id], 'unit_price' => 1000, 'cost_price' => 500, 'opening_quantity' => 5],
        ['value_ids' => [$color->values->firstWhere('name', 'Blue')->id], 'unit_price' => 2000, 'cost_price' => 500, 'opening_quantity' => 5],
    ]);
    $polo->refresh();

    return [
        'polo' => $polo,
        'red'  => $polo->variants()->where('variant_label', 'Red')->first(),
        'blue' => $polo->variants()->where('variant_label', 'Blue')->first(),
    ];
}

function vdDiscount(Business $business, Product $product, string $type, float $value, string $name = 'Sale'): ProductDiscount
{
    return ProductDiscount::forceCreate([
        'business_id' => $business->id, 'product_id' => $product->id, 'name' => $name,
        'discount_type' => $type, 'discount_value' => $value, 'is_active' => true,
    ]);
}

/** A POS API controller bound to $business (skips the token / membership lookup). */
function vdController(string $class, Business $business): object
{
    $GLOBALS['vdBusiness'] = $business;
    $code = 'return new class(...$args) extends \\'.$class.' {
        protected function businessOrAbort(\Illuminate\Http\Request $request): \Modules\Business\Models\Business
        {
            return $GLOBALS["vdBusiness"];
        }
    };';
    $ctor = (new ReflectionClass($class))->getConstructor();
    $args = $ctor ? array_map(fn ($p) => app($p->getType()->getName()), $ctor->getParameters()) : [];

    return eval($code); // $args is in scope for the anonymous subclass
}

/** POS sale tables needed by SaleService::checkout. */
function vdRunSaleMigrations(): void
{
    foreach ([
        '2026_04_30_113600_create_bank_types_table.php',
        '2026_04_30_113700_create_accounts_table.php',
        '2026_04_30_114500_add_business_id_to_accounts_table.php',
        '2026_04_30_115800_create_banks_table.php',
        '2026_04_30_115900_add_bank_id_to_accounts_table.php',
        '2026_04_30_121500_add_current_balance_to_accounts_table.php',
        '2026_05_02_121000_add_branch_id_to_accounts_table.php',
        '2026_06_17_110000_add_category_to_accounts_table.php',
    ] as $file) {
        (require base_path('Modules/Account/database/migrations/'.$file))->up();
    }

    (require base_path('Modules/Service/database/migrations/2026_06_15_200100_create_service_items_table.php'))->up();

    $dir = base_path('Modules/Pos/database/migrations/');
    foreach ([
        '2026_05_28_100000_create_pos_sales_table.php',
        '2026_05_28_100100_create_pos_sale_items_table.php',
        '2026_05_28_110000_add_channel_to_pos_sales_table.php',
        '2026_05_28_120000_add_discount_amount_to_pos_sales_table.php',
        '2026_05_29_100000_add_cash_tender_fields_to_pos_sales_table.php',
        '2026_06_02_100000_create_pos_customers_table.php',
        '2026_06_02_100100_add_customer_id_to_pos_sales_table.php',
        '2026_06_02_120000_add_selling_unit_to_pos_sale_items_table.php',
        '2026_06_04_100000_add_settlement_fields_to_pos_sales_table.php',
        '2026_06_09_023850_add_branch_id_to_pos_sales_table.php',
        '2026_06_09_023850_add_discount_amount_to_pos_sale_items_table.php',
        '2026_06_18_200000_add_service_item_id_to_pos_sale_items_table.php',
        '2026_06_18_200100_make_product_id_nullable_on_pos_sale_items_table.php',
        '2026_07_21_100000_create_pos_counters_table.php',
        '2026_07_21_120000_add_warranty_to_pos_sale_items_table.php',
        '2026_08_01_120000_add_credit_due_date_to_pos_sales_table.php',
        '2026_08_25_120000_add_custom_requirement_values_to_pos_sale_items_table.php',
        '2026_10_01_100000_create_pos_gift_cards_table.php',
        '2026_10_01_110000_create_pos_gift_card_groups_table.php',
        '2026_10_01_120000_create_pos_coupons_table.php',
        '2026_10_12_100000_add_offline_fields_to_pos_sales_table.php',
    ] as $file) {
        (require $dir.$file)->up();
    }

    // Job order columns (the real migration adds an FK to job_orders, which this test does not need).
    \Illuminate\Support\Facades\Schema::table('pos_sales', function (\Illuminate\Database\Schema\Blueprint $t) {
        $t->decimal('job_advance_amount', 14, 2)->default(0);
    });
    \Illuminate\Support\Facades\Schema::table('pos_sale_items', function (\Illuminate\Database\Schema\Blueprint $t) {
        $t->unsignedBigInteger('job_order_id')->nullable();
    });
}

function vdCards(Business $business, ...$args): \Illuminate\Support\Collection
{
    return collect(app(PosCatalogService::class)->productCardsForPos($business, ...$args)['data']);
}

test('a discount on the main product prices every variant card and the main card', function () {
    $business = vdBusiness();
    ['polo' => $polo, 'red' => $red] = vdPolo($business);
    vdDiscount($business, $polo, 'percentage', 10, 'Polo week');

    $flat = vdCards($business)->keyBy('id');
    expect($flat[$red->id]['discounted_sell_price'])->toBe(900.0)
        ->and($flat[$red->id]['discount']['name'])->toBe('Polo week')
        ->and($flat[$red->id]['layers'][0]['unit_sell_price'])->toBe(900.0);

    // Variant picker (parent filter) agrees with the flat list
    $picker = vdCards($business, parentId: $polo->id)->keyBy('variant_label');
    expect($picker['Red']['discounted_sell_price'])->toBe(900.0)
        ->and($picker['Blue']['discounted_sell_price'])->toBe(1800.0);

    // Desktop grouped list: main card shows the "from" price with the discount
    $main = vdCards($business, variantMode: PosCatalogService::VARIANTS_GROUP)->firstWhere('id', $polo->id);
    expect($main['unit_sell_price'])->toBe(1000.0)
        ->and($main['discounted_sell_price'])->toBe(900.0);
});

test('a variant discount and a main product discount: the better price for the customer wins', function () {
    $business = vdBusiness();
    ['polo' => $polo, 'red' => $red, 'blue' => $blue] = vdPolo($business);
    vdDiscount($business, $polo, 'flat', 150, 'Main');   // Red 850, Blue 1850
    vdDiscount($business, $red, 'flat', 100, 'Red only'); // Red 900 -> main wins
    vdDiscount($business, $blue, 'percentage', 10, 'Blue only'); // Blue 1800 -> own wins

    $cards = vdCards($business)->keyBy('id');
    expect($cards[$red->id]['discounted_sell_price'])->toBe(850.0)
        ->and($cards[$red->id]['discount']['name'])->toBe('Main')
        ->and($cards[$blue->id]['discounted_sell_price'])->toBe(1800.0)
        ->and($cards[$blue->id]['discount']['name'])->toBe('Blue only');
});

test('on an equal price the variant keeps its own discount', function () {
    $business = vdBusiness();
    ['polo' => $polo, 'red' => $red] = vdPolo($business);
    vdDiscount($business, $polo, 'flat', 100, 'Main');
    vdDiscount($business, $red, 'flat', 100, 'Own');

    expect(vdCards($business)->firstWhere('id', $red->id)['discount']['name'])->toBe('Own');
});

test('checkout charges the variant the same discounted price the card showed', function () {
    $business = vdBusiness();
    ['polo' => $polo, 'red' => $red, 'blue' => $blue] = vdPolo($business);
    vdDiscount($business, $polo, 'percentage', 10);
    vdDiscount($business, $blue, 'flat', 500, 'Blue only'); // 1500 beats 1800

    vdRunSaleMigrations();
    $user = User::query()->firstOrFail();
    $sale = app(SaleService::class)->checkout(
        $business, $user,
        [['product_id' => $red->id, 'quantity' => 2], ['product_id' => $blue->id, 'quantity' => 1]],
        'cash', null, null, null, deferSettlement: true,
    );

    $items = DB::table('pos_sale_items')->where('pos_sale_id', $sale->id)->get()->keyBy('product_id');
    $cards = vdCards($business)->keyBy('id');

    expect((float) $items[$red->id]->unit_sell_price)->toBe($cards[$red->id]['discounted_sell_price'])
        ->and((float) $items[$red->id]->unit_sell_price)->toBe(900.0)
        ->and((float) $items[$red->id]->discount_amount)->toBe(100.0)
        ->and((float) $items[$blue->id]->unit_sell_price)->toBe(1500.0)
        ->and((float) $sale->fresh()->subtotal)->toBe(3300.0);
});

test('a campaign on the main product lists the main card and prices its variants', function () {
    $business = vdBusiness();
    ['polo' => $polo, 'red' => $red] = vdPolo($business);
    $plain = vdProduct($business, ['name' => 'Cap', 'sku' => 'CAP', 'unit_price' => 300]);
    $campaign = SaleCampaign::forceCreate([
        'business_id' => $business->id, 'name' => 'Summer', 'mode' => 'individual',
        'is_long_term' => true, 'is_active' => true,
    ]);
    $campaign->items()->createMany([
        ['product_id' => $polo->id, 'discount_type' => 'flat', 'discount_value' => 200, 'sort_order' => 0],
        ['product_id' => $plain->id, 'discount_type' => 'flat', 'discount_value' => 50, 'sort_order' => 1],
    ]);

    $groups = app(PosCatalogService::class)->productsGroupedByCampaign($business);
    $cards = collect($groups[0]['products'])->keyBy('id');
    expect($cards->keys()->sort()->values()->all())->toBe([$polo->id, $plain->id])
        ->and($cards[$polo->id]['has_variants'])->toBeTrue()
        ->and($cards[$polo->id]['requires_variant_pick'])->toBeTrue()
        ->and($cards[$polo->id]['discounted_sell_price'])->toBe(800.0)
        ->and($cards[$plain->id]['discounted_sell_price'])->toBe(250.0);

    $red = vdCards($business, parentId: $polo->id)->firstWhere('id', $red->id);
    expect($red['discounted_sell_price'])->toBe(800.0)
        ->and($red['discount']['campaign_id'])->toBe($campaign->id);

    // "Discounted only" filter: grouped shows the main product, flat shows its variants
    $grouped = vdCards($business, discountOnly: true, variantMode: PosCatalogService::VARIANTS_GROUP);
    expect($grouped->pluck('id')->sort()->values()->all())->toBe([$polo->id, $plain->id]);
    $flat = vdCards($business, discountOnly: true);
    expect($flat->pluck('name')->sort()->values()->all())->toBe(['Cap', 'Polo T-Shirt - Blue', 'Polo T-Shirt - Red']);
});

test('a manual discount on the main product also shows in the discounted-only filter', function () {
    $business = vdBusiness();
    ['polo' => $polo] = vdPolo($business);
    vdProduct($business, ['name' => 'Cap', 'sku' => 'CAP']);
    vdDiscount($business, $polo, 'flat', 10);

    expect(vdCards($business, discountOnly: true, variantMode: PosCatalogService::VARIANTS_GROUP)->pluck('id')->all())->toBe([$polo->id])
        ->and(vdCards($business, discountOnly: true)->count())->toBe(2);
});

test('the offline sync fingerprint of a variant changes when its main product discount changes', function () {
    $business = vdBusiness();
    ['polo' => $polo, 'red' => $red] = vdPolo($business);
    $plain = vdProduct($business, ['name' => 'Cap', 'sku' => 'CAP']);
    // Minimal invoice / quotation tables for the sync's reserved-stock query
    foreach (['invoice' => 'invoices', 'quotation' => 'quotations'] as $fk => $table) {
        \Illuminate\Support\Facades\Schema::create($table, function ($t) {
            $t->id();
            $t->unsignedBigInteger('business_id');
            $t->string('status');
        });
        \Illuminate\Support\Facades\Schema::create($fk.'_items', function ($t) use ($fk) {
            $t->id();
            $t->unsignedBigInteger($fk.'_id');
            $t->unsignedBigInteger('product_id')->nullable();
            $t->decimal('quantity', 15, 3);
        });
    }
    $sync = app(PosProductSyncService::class);
    $fp = fn () => collect($sync->index($business, null, false, false)['items'])->pluck('fp', 'id');

    $before = $fp();
    $discount = vdDiscount($business, $polo, 'percentage', 10);
    $after = $fp();
    expect($after[$red->id])->not->toBe($before[$red->id])
        ->and($after[$plain->id])->toBe($before[$plain->id]);

    $discount->update(['discount_value' => 20]);
    expect($fp()[$red->id])->not->toBe($after[$red->id]);

    // The cached card itself carries the discounted price
    $card = collect($sync->cardsByIds($business, [$red->id], null, false, false))->first();
    expect($card['discounted_sell_price'])->toBe(800.0);
});

test('products without variants are priced exactly as before', function () {
    $business = vdBusiness();
    $cap = vdProduct($business, ['name' => 'Cap', 'sku' => 'CAP', 'unit_price' => 300]);
    app(ProductStockLayerService::class)->createManualLayer($business, $cap, 4, 100, 300);
    vdDiscount($business, $cap, 'flat', 40, 'Small');
    vdDiscount($business, $cap, 'percentage', 20, 'Big'); // 240 beats 260

    $card = vdCards($business)->firstWhere('id', $cap->id);
    expect($card['discounted_sell_price'])->toBe(240.0)
        ->and($card['discount']['name'])->toBe('Big')
        ->and(array_keys($card))->toContain('parent_product_id');

    $candidates = app(\Modules\Product\Services\ProductPricingCandidatesService::class)->activeForProducts($business, [$cap->id]);
    $old = app(\Modules\Product\Services\ProductDiscountService::class)->activeForProducts($business, [$cap->id])
        ->concat(app(\Modules\Product\Services\SaleCampaignService::class)->activeForProducts($business, [$cap->id]));
    expect($candidates->map(fn ($c) => [$c->product_id, $c->name, (float) $c->discount_value])->all())
        ->toBe($old->map(fn ($c) => [$c->product_id, $c->name, (float) $c->discount_value])->all());
});

test('the stock transfer picker still excludes main products; discount pickers can ask for them', function () {
    $business = vdBusiness();
    vdPolo($business);
    $controller = vdController(PosProductDiscountApiController::class, $business);
    $call = function (array $query) use ($controller) {
        $request = \Illuminate\Http\Request::create('/api/v1/pos/discounts/product-options', 'GET', $query);

        return collect($controller->productOptions($request)->getData(true)['data']);
    };

    $transfer = $call(['q' => 'Polo']);
    expect($transfer->pluck('name')->sort()->values()->all())->toBe(['Polo T-Shirt - Blue', 'Polo T-Shirt - Red'])
        ->and(array_keys($transfer->first()))->toBe(['id', 'name', 'selling_price', 'selling_units']);

    $discount = $call(['q' => 'Polo', 'include_main' => 1]);
    expect($discount->pluck('name')->all())->toContain('Polo T-Shirt (all variants)')
        ->and($discount->firstWhere('is_main', true)['selling_units'])->toBe([]);
});
