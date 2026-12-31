<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Restaurant\Models\Order;

// An order paid offline in the desktop app: its sale is dated when the customer paid, not when it uploaded.
beforeEach(function () {
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    foreach (['hr_employees', 'business_members'] as $name) {
        Schema::create($name, function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('business_id');
            $t->string('role')->nullable();
            $t->json('permissions')->nullable();
            $t->string('status')->nullable();
            $t->timestamps();
        });
    }
    Schema::create('file_manager_files', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('stored_path');
        $t->string('disk')->nullable();
        $t->timestamps();
    });
    Schema::create('products', fn (Blueprint $t) => $t->id());
    Schema::create('pos_sales', function (Blueprint $t) {
        $t->id();
        foreach (['business_id', 'user_id', 'credit_account_id'] as $c) {
            $t->unsignedBigInteger($c)->nullable();
        }
        foreach (['sale_number', 'status', 'payment_method', 'channel', 'notes'] as $c) {
            $t->string($c)->nullable();
        }
        foreach (['subtotal', 'total', 'amount_paid', 'amount_tendered', 'change_amount'] as $c) {
            $t->decimal($c, 14, 2)->default(0);
        }
        $t->boolean('is_settled')->default(false);
        $t->timestamp('sold_at')->nullable();
        $t->timestamp('settled_at')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    // No recipes here, so no ingredients to take out of stock
    Schema::create('restaurant_ingredients', fn (Blueprint $t) => $t->id());
    Schema::create('restaurant_recipe_ingredients', function (Blueprint $t) {
        $t->unsignedBigInteger('menu_item_id');
        $t->unsignedBigInteger('ingredient_id');
        $t->decimal('quantity_required', 10, 3)->default(0);
        $t->timestamps();
    });
    Schema::create('pos_sale_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('pos_sale_id');
        $t->string('product_name');
        foreach (['quantity', 'unit_cost', 'unit_sell_price', 'line_total'] as $c) {
            $t->decimal($c, 14, 2)->nullable();
        }
        $t->integer('sort_order')->default(0);
        $t->timestamps();
    });
    (require base_path('Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php'))->up();

    Schema::disableForeignKeyConstraints();
    foreach ([
        '2026_06_18_400100_create_restaurant_menu_categories_table',
        '2026_06_18_400200_create_restaurant_menu_items_table',
        '2026_06_18_400300_create_restaurant_tables_table',
        '2026_06_18_400400_create_restaurant_orders_table',
        '2026_06_18_400500_create_restaurant_order_items_table',
        '2026_06_18_400600_create_restaurant_reservations_table',
        '2026_06_27_210000_add_product_id_to_restaurant_order_items',
        '2026_12_18_100000_scope_restaurant_order_numbers_and_store_stock_allocations',
        '2026_12_18_110000_add_delivery_details_to_restaurant_orders',
        '2026_12_18_120000_add_service_charge_and_tax_to_restaurant_orders',
        '2026_12_18_130000_add_options_to_restaurant_menu_and_order_items',
        '2026_12_18_140000_create_restaurant_order_payments_table',
        '2026_12_21_100000_create_restaurant_menus_tables',
        '2026_12_24_110000_add_food_cost_to_restaurant_order_items',
        '2026_12_24_120000_add_payment_method_to_restaurant_orders',
        '2026_12_24_130000_add_bill_order_id_to_restaurant_orders',
        '2026_12_24_150000_add_sold_out_to_restaurant_menu_items',
        '2026_12_24_170000_add_waiter_name_and_no_show_bookings',
        '2026_12_24_180000_add_discount_details_to_restaurant_orders',
        '2026_12_24_190000_add_combos_to_restaurant_menu_and_order_items',
        '2026_12_29_100000_add_delivery_services_to_restaurant',
        '2026_12_29_110000_add_outsourced_items_to_restaurant',
    ] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }
    if (! Schema::hasColumn('restaurant_menu_items', 'file_manager_file_id')) {
        Schema::table('restaurant_menu_items', fn (Blueprint $t) => $t->unsignedBigInteger('file_manager_file_id')->nullable());
    }
    if (! Schema::hasTable('restaurant_menu_item_categories')) {
        Schema::create('restaurant_menu_item_categories', function (Blueprint $t) {
            $t->unsignedBigInteger('menu_item_id');
            $t->unsignedBigInteger('menu_category_id');
            $t->integer('sort_order')->default(0);
        });
    }

    DB::table('businesses')->insert([
        ['id' => 3, 'user_id' => 1, 'name' => 'Cafe'],
        ['id' => 4, 'user_id' => 2, 'name' => 'Other'],
    ]);
    DB::table('restaurant_menu_items')->insert([
        'id' => 1, 'business_id' => 3, 'name' => 'Rice', 'price' => 500, 'wholesale_price' => 450,
        'service_prices' => json_encode(['uber_eats' => ['price' => 700, 'wholesale' => 650], 'pickme_food' => ['price' => 600]]),
        'option_groups'  => json_encode([['id' => 'g', 'name' => 'Size', 'min' => 0, 'max' => 1, 'options' => [['id' => 'big', 'name' => 'Large', 'price' => 100]]]]),
    ]);
    DB::table('restaurant_menu_items')->insert(['id' => 2, 'business_id' => 3, 'name' => 'Tea', 'price' => 100]);

    $user = new User();
    $user->id = 1;
    $this->actingAs($user, 'sanctum');
    $this->withHeader('X-Business-Id', '3');
});

/** Place a takeaway for one Tea and take the payment. */
function ropPay(array $extra = []): array
{
    $id = test()->postJson('/api/v1/pos/restaurant/orders', [
        'order_type' => 'takeaway',
        'items'      => [['menu_item_id' => 2, 'name' => 'Tea', 'quantity' => 1, 'unit_price' => 100]],
    ])->assertCreated()->json('data.id');

    return [$id, test()->postJson("/api/v1/pos/restaurant/orders/{$id}/complete", ['payment_method' => 'cash', 'amount_tendered' => 100] + $extra)];
}

it('dates the sale when the order was paid offline', function () {
    $this->travelTo('2026-12-31 09:00:00');
    [$id, $res] = ropPay(['occurred_at' => '2026-12-30T13:15:00.000Z']);
    $res->assertOk();

    $sale = DB::table('pos_sales')->find(Order::find($id)->sale_id);
    $paid = \Carbon\Carbon::parse('2026-12-30T13:15:00Z')->setTimezone(config('app.timezone'))->toDateTimeString();
    expect($sale->sold_at)->toBe($paid)
        ->and($sale->settled_at)->toBe($paid)
        ->and(Order::find($id)->status)->toBe('paid');
});

it('uses the current time for a normal payment, and for a till whose clock runs ahead', function (array $extra) {
    $this->travelTo('2026-12-31 09:00:00');
    ropPay($extra)[1]->assertOk();

    expect(DB::table('pos_sales')->value('sold_at'))->toBe('2026-12-31 09:00:00');
})->with(['online' => [[]], 'clock ahead' => [['occurred_at' => '2027-01-05T00:00:00Z']]]);

it('refuses a payment older than 7 days, like other offline sales', function () {
    $this->travelTo('2026-12-31 09:00:00');
    [$id, $res] = ropPay(['occurred_at' => '2026-12-20T10:00:00Z']);

    $res->assertStatus(422)->assertJsonValidationErrors('occurred_at');
    expect(DB::table('pos_sales')->count())->toBe(0)->and(Order::find($id)->status)->not->toBe('paid');
});
