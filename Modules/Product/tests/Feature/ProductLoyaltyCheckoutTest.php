<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Services\SaleService;
use Modules\Product\Models\Product;
use Modules\Product\Services\ProductLoyaltyPricingService;
use Modules\Product\Services\ProductStockLayerService;

// A customer picked in the POS cart pays the loyalty price at checkout, the
// same price the desktop cart shows. Only the tables checkout touches (the
// full migration set has MySQL-only statements that SQLite can't run).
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
            continue;
        }
        (require $file)->up();
    }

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
        '2026_07_21_140000_add_customer_type_to_pos_customers_table.php',
        '2026_08_01_120000_add_credit_due_date_to_pos_sales_table.php',
        '2026_08_25_120000_add_custom_requirement_values_to_pos_sale_items_table.php',
        '2026_10_01_100000_create_pos_gift_cards_table.php',
        '2026_10_01_110000_create_pos_gift_card_groups_table.php',
        '2026_10_01_120000_create_pos_coupons_table.php',
        '2026_10_12_100000_add_offline_fields_to_pos_sales_table.php',
    ] as $file) {
        (require $dir.$file)->up();
    }

    // Job order columns (the real migration adds an FK to job_orders, not needed here).
    \Illuminate\Support\Facades\Schema::table('pos_sales', function (\Illuminate\Database\Schema\Blueprint $t) {
        $t->decimal('job_advance_amount', 14, 2)->default(0);
    });
    \Illuminate\Support\Facades\Schema::table('pos_sale_items', function (\Illuminate\Database\Schema\Blueprint $t) {
        $t->unsignedBigInteger('job_order_id')->nullable();
    });
});

function lcBusiness(): Business
{
    $userId = DB::table('users')->insertGetId([
        'name' => 'Owner', 'email' => 'owner'.uniqid().'@example.test', 'password' => 'x',
    ]);
    $id = DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Shop', 'category' => 'retail']);

    return Business::findOrFail($id);
}

/** A loyalty product selling at 500 with 10 in stock. */
function lcProduct(Business $business, array $attrs = []): Product
{
    $product = Product::forceCreate(array_merge([
        'business_id' => $business->id, 'name' => 'Paper Ream', 'sku' => 'PR'.uniqid(),
        'unit_price' => 500, 'stock_quantity' => 0, 'is_active' => true,
        'loyalty_redeemable' => true,
    ], $attrs));
    app(ProductStockLayerService::class)->createManualLayer($business, $product, 10, 300, 500);

    return $product->refresh();
}

function lcCustomer(Business $business, string $type = 'retail'): int
{
    return DB::table('pos_customers')->insertGetId([
        'business_id' => $business->id, 'name' => 'Anjali', 'customer_type' => $type,
    ]);
}

function lcCheckout(Business $business, Product $product, ?int $customerId, float $qty = 1)
{
    $sale = app(SaleService::class)->checkout(
        $business, User::query()->firstOrFail(),
        [['product_id' => $product->id, 'quantity' => $qty]],
        'cash', null, null, null, customerId: $customerId, deferSettlement: true,
    );

    return DB::table('pos_sale_items')->where('pos_sale_id', $sale->id)->first();
}

test('a customer pays the loyalty price and the saving is recorded as discount', function () {
    $business = lcBusiness();
    $product = lcProduct($business, ['loyalty_price' => 400]);

    $item = lcCheckout($business, $product, lcCustomer($business), 2);

    expect((float) $item->unit_sell_price)->toBe(400.0)
        ->and((float) $item->discount_amount)->toBe(100.0)
        ->and((float) $item->line_total)->toBe(800.0);
});

test('a walk-in sale keeps the normal price', function () {
    $business = lcBusiness();
    $product = lcProduct($business, ['loyalty_price' => 400]);

    expect((float) lcCheckout($business, $product, null)->unit_sell_price)->toBe(500.0);
});

test('a wholesale customer pays the loyalty wholesale price', function () {
    $business = lcBusiness();
    $product = lcProduct($business, ['loyalty_price' => 400, 'loyalty_wholesale_price' => 350]);

    expect((float) lcCheckout($business, $product, lcCustomer($business, 'wholesale'))->unit_sell_price)->toBe(350.0);
});

test('the loyalty offer applies on top of the price', function (string $type, ?float $value, float $expected) {
    $business = lcBusiness();
    $product = lcProduct($business, ['loyalty_offer_type' => $type, 'loyalty_offer_value' => $value]);

    expect((float) lcCheckout($business, $product, lcCustomer($business))->unit_sell_price)->toBe($expected);
})->with([
    ['flat', 50, 450.0],
    ['percentage', 10, 450.0],
    ['free', null, 0.0],
]);

test('a not-for-sale loyalty product cannot be sold to a customer', function () {
    $business = lcBusiness();
    $product = lcProduct($business, ['loyalty_offer_type' => 'not_for_sale']);

    lcCheckout($business, $product, lcCustomer($business));
})->throws(ValidationException::class);

test('a product that is not loyalty redeemable is not repriced', function () {
    $business = lcBusiness();
    $product = lcProduct($business, ['loyalty_redeemable' => false, 'loyalty_price' => 400]);

    expect((float) lcCheckout($business, $product, lcCustomer($business))->unit_sell_price)->toBe(500.0);
});

test('unitPriceFor falls back to the normal price when no loyalty price is set', function () {
    $product = new Product(['loyalty_redeemable' => true, 'loyalty_offer_type' => 'percentage', 'loyalty_offer_value' => 20]);

    expect(app(ProductLoyaltyPricingService::class)->unitPriceFor($product, 'retail', 250))->toBe(200.0);
});
