<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Models\PosCashier;
use Modules\Restaurant\Http\Middleware\RequireRestaurantPermission;

// Restaurant API: which staff permission opens what. Owners, admins and cashiers do everything.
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
    Schema::disableForeignKeyConstraints();
    foreach ([
        '2026_06_18_400200_create_restaurant_menu_items_table',
        '2026_06_27_100000_create_restaurant_ingredients_table',
        '2026_06_18_400300_create_restaurant_tables_table',
        '2026_06_18_400400_create_restaurant_orders_table',
        '2026_06_18_400500_create_restaurant_order_items_table',
        '2026_06_18_400600_create_restaurant_reservations_table',
        '2026_12_18_110000_add_delivery_details_to_restaurant_orders',
        '2026_12_18_120000_add_service_charge_and_tax_to_restaurant_orders',
        '2026_12_18_140000_create_restaurant_order_payments_table',
        '2026_12_24_120000_add_payment_method_to_restaurant_orders',
        '2026_12_24_130000_add_bill_order_id_to_restaurant_orders',
        '2026_12_24_140000_create_restaurant_item_removals_table',
        '2026_12_24_170000_add_waiter_name_and_no_show_bookings',
        '2026_12_24_180000_add_discount_details_to_restaurant_orders',
        '2026_12_24_190000_add_combos_to_restaurant_menu_and_order_items',
        '2026_12_29_100000_add_delivery_services_to_restaurant',
        '2026_12_29_110000_add_outsourced_items_to_restaurant',
        '2026_12_29_120000_add_expiry_to_restaurant_ingredients',
    ] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }

    DB::table('businesses')->insert(['id' => 3, 'user_id' => 1, 'name' => 'Cafe']);
    DB::table('restaurant_orders')->insert(['id' => 7, 'business_id' => 3, 'order_number' => 'O7', 'order_type' => 'takeaway', 'status' => 'pending']);
    DB::table('restaurant_menu_items')->insert(['id' => 50, 'business_id' => 3, 'name' => 'Kottu', 'price' => 900]);
    DB::table('restaurant_ingredients')->insert(['id' => 60, 'business_id' => 3, 'name' => 'Rice', 'unit' => 'kg', 'quantity' => 5]);
    DB::table('restaurant_order_items')->insert(['id' => 70, 'order_id' => 7, 'name' => 'Kottu', 'quantity' => 2, 'unit_price' => 900]);
    DB::table('restaurant_tables')->insert(['id' => 90, 'business_id' => 3, 'name' => 'T9', 'status' => 'available']);
    DB::table('restaurant_reservations')->insert(['id' => 80, 'business_id' => 3, 'customer_name' => 'Nimal', 'party_size' => 2, 'reserved_at' => now()]);
    $this->withHeader('X-Business-Id', '3');
});

/** Sign in as staff (user 8) with these permissions, or this role. */
function rpmStaff(array $perms, string $role = 'staff'): void
{
    DB::table('business_members')->updateOrInsert(
        ['user_id' => 8, 'business_id' => 3],
        ['role' => $role, 'status' => 'active', 'permissions' => json_encode($perms)],
    );
    rpmActAs(8);
}

function rpmActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

const RPM_BASE = '/api/v1/pos/restaurant';

it('has a permission on every restaurant route, or checks it in the reports controller', function () {
    $open = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_contains((string) $r->getName(), 'api.restaurant.') && ! str_contains($r->getName(), 'restaurant.reports.'))
        ->each(fn ($r) => expect($r->gatherMiddleware())->not->toBeEmpty())
        ->reject(fn ($r) => collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, RequireRestaurantPermission::class . ':rst_')));

    expect($open->map->getName()->values()->all())->toBe([]);
});

it('refuses each action without its permission and lets it through with it', function (string $method, string $path, array $allowed) {
    $all = ['rst_pos', 'rst_orders', 'rst_floor', 'rst_menu', 'rst_ingredients', 'rst_kitchen', 'rst_reports'];

    rpmStaff(array_values(array_diff($all, $allowed)));
    $this->json($method, RPM_BASE . $path)->assertForbidden();

    // Past the permission check these empty requests fail on their contents instead.
    foreach ($allowed as $perm) {
        rpmStaff([$perm]);
        expect($this->json($method, RPM_BASE . $path)->status())->not->toBe(403);
    }
})->with([
    'take an order'        => ['POST', '/orders', ['rst_pos', 'rst_orders']],
    'add items'            => ['POST', '/orders/7/items', ['rst_pos', 'rst_orders']],
    'take payment'         => ['POST', '/orders/7/complete', ['rst_pos']],
    'remove a dish'        => ['POST', '/orders/7/items/70/remove', ['rst_orders']],
    'take part of a bill'  => ['POST', '/orders/pay-part', ['rst_pos']],
    'see orders'           => ['GET', '/orders', ['rst_pos', 'rst_orders', 'rst_kitchen']],
    'station ready'        => ['PATCH', '/orders/7/station-status', ['rst_pos', 'rst_orders', 'rst_kitchen']],
    'add a table'          => ['POST', '/tables', ['rst_floor']],
    'give a discount'      => ['POST', '/orders/discount', ['rst_discount']],
    'move a table'         => ['POST', '/tables/90/move', ['rst_pos', 'rst_orders']],
    'book a table'         => ['POST', '/reservations', ['rst_floor']],
    'seat booked guests'   => ['PATCH', '/reservations/80/status', ['rst_floor', 'rst_pos']],
    'add a dish'           => ['POST', '/menu-items', ['rst_menu']],
    'mark sold out'        => ['PUT', '/sold-out/50', ['rst_pos', 'rst_kitchen', 'rst_menu']],
    'add a menu'           => ['POST', '/menus', ['rst_menu']],
    'add an ingredient'    => ['POST', '/ingredients', ['rst_ingredients']],
    'enter waste'          => ['POST', '/ingredients/60/waste', ['rst_ingredients']],
    'count stock'          => ['POST', '/stock-counts', ['rst_ingredients']],
    'buy ingredients'      => ['POST', '/purchase-orders', ['rst_ingredients']],
    'kitchen screen setup' => ['PUT', '/kitchen-display', ['rst_kitchen']],
]);

it('lets the kitchen move an order along but not cancel it', function () {
    rpmStaff(['rst_kitchen']);
    $this->patchJson(RPM_BASE . '/orders/7/status', ['status' => 'cancelled'])->assertForbidden();
    $this->patchJson(RPM_BASE . '/orders/7/status', ['status' => 'paid'])->assertForbidden();
    $this->patchJson(RPM_BASE . '/orders/7/status', ['status' => 'preparing'])->assertOk();

    rpmStaff(['rst_pos']);
    $this->patchJson(RPM_BASE . '/orders/7/status', ['status' => 'cancelled'])->assertForbidden();
    $this->deleteJson(RPM_BASE . '/orders/7')->assertForbidden();

    rpmStaff(['rst_orders']);
    $this->patchJson(RPM_BASE . '/orders/7/status', ['status' => 'cancelled', 'food_made' => false])->assertOk();
    expect(DB::table('restaurant_orders')->value('status'))->toBe('cancelled');
});

it('lets a kitchen station move its dishes along, once', function () {
    (require base_path('Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php'))->up();
    rpmStaff(['rst_kitchen']);

    $this->patchJson(RPM_BASE . '/orders/7/station-status', ['station_id' => 'kitchen', 'status' => 'preparing'])
        ->assertOk()
        ->assertJsonPath('data.status', 'preparing')
        ->assertJsonPath('data.items.0.status', 'preparing')
        ->assertJsonPath('data.items.0.station_id', 'kitchen');
    $this->patchJson(RPM_BASE . '/orders/7/station-status', ['station_id' => 'kitchen', 'status' => 'preparing'])
        ->assertUnprocessable();
    $this->patchJson(RPM_BASE . '/orders/7/station-status', ['station_id' => 'kitchen', 'status' => 'paid'])
        ->assertUnprocessable();
});

it('lets POS staff seat guests or mark a no-show, but not cancel a booking', function () {
    rpmStaff(['rst_pos']);
    $this->patchJson(RPM_BASE . '/reservations/80/status', ['status' => 'cancelled'])->assertForbidden();
    $this->patchJson(RPM_BASE . '/reservations/80/status', ['status' => 'no_show'])->assertOk()->assertJsonPath('data.status_label', 'No-show');
    $this->patchJson(RPM_BASE . '/reservations/80/status', ['status' => 'seated'])->assertOk();

    rpmStaff(['rst_floor']);
    $this->patchJson(RPM_BASE . '/reservations/80/status', ['status' => 'cancelled'])->assertOk();
});

it('moves a table through the API, never to or from another business', function () {
    DB::table('restaurant_tables')->insert([
        ['id' => 91, 'business_id' => 3, 'name' => 'T10', 'status' => 'available'],
        ['id' => 92, 'business_id' => 4, 'name' => 'Theirs', 'status' => 'available'],
    ]);
    DB::table('restaurant_orders')->insert(['id' => 8, 'business_id' => 3, 'table_id' => 90, 'order_number' => 'O8', 'order_type' => 'dine_in', 'status' => 'pending']);
    rpmStaff(['rst_pos']);

    $this->postJson(RPM_BASE . '/tables/90/move', ['to_table_id' => 92, 'merge' => false])->assertUnprocessable();
    $this->postJson(RPM_BASE . '/tables/92/move', ['to_table_id' => 91, 'merge' => false])->assertNotFound();
    $this->postJson(RPM_BASE . '/tables/90/move', ['to_table_id' => 91, 'merge' => true])->assertUnprocessable();
    $this->postJson(RPM_BASE . '/tables/90/move', ['to_table_id' => 91, 'merge' => false])->assertOk()
        ->assertJsonPath('data.from.status', 'available')
        ->assertJsonPath('data.to.status', 'occupied')
        ->assertJsonPath('data.orders.0.table.name', 'T10');
});

it('gives a bill discount through the API, with a reason, only on this business', function () {
    DB::table('restaurant_orders')->insert(['id' => 9, 'business_id' => 4, 'order_number' => 'X9', 'order_type' => 'takeaway', 'status' => 'pending']);
    rpmStaff(['rst_discount']);

    $this->postJson(RPM_BASE . '/orders/discount', ['order_ids' => [7], 'type' => 'percent', 'value' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors(['reason' => 'Choose a reason for the discount.']);
    $this->postJson(RPM_BASE . '/orders/discount', ['order_ids' => [9], 'type' => 'percent', 'value' => 10, 'reason' => 'x'])->assertUnprocessable();
    $this->postJson(RPM_BASE . '/orders/discount', ['order_ids' => [7], 'type' => 'percent', 'value' => 10, 'reason' => 'Regular customer'])->assertOk()
        ->assertJsonPath('data.0.discount_amount', 180)
        ->assertJsonPath('data.0.discount_label', 'Discount (10%) - Regular customer')
        ->assertJsonPath('data.0.total', 1620);
    $this->postJson(RPM_BASE . '/orders/discount', ['order_ids' => [7], 'type' => null])->assertOk()
        ->assertJsonPath('data.0.discount_amount', 0)->assertJsonPath('data.0.discount_label', null);
});

it('takes a discount picked before the first send, but only from staff who may give one', function () {
    Schema::create('settings', function (Blueprint $t) {
        $t->id();
        $t->string('scope_type');
        $t->unsignedBigInteger('scope_id');
        $t->string('key');
        $t->text('value')->nullable();
        $t->string('value_type')->default('string');
        $t->timestamps();
    });
    foreach (['2026_06_27_210000_add_product_id_to_restaurant_order_items', '2026_12_18_100000_scope_restaurant_order_numbers_and_store_stock_allocations', '2026_12_18_130000_add_options_to_restaurant_menu_and_order_items', '2026_12_24_110000_add_food_cost_to_restaurant_order_items'] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }
    $body = ['order_type' => 'takeaway', 'items' => [['name' => 'Kottu', 'quantity' => 2, 'unit_price' => 500]],
        'discount' => ['type' => 'percent', 'value' => 10, 'reason' => 'Birthday']];

    rpmStaff(['rst_pos']);
    $this->postJson(RPM_BASE . '/orders', $body)->assertCreated()->assertJsonPath('data.discount_amount', 0)->assertJsonPath('data.total', 1000);

    rpmStaff(['rst_pos', 'rst_discount']);
    $this->postJson(RPM_BASE . '/orders', $body)->assertCreated()
        ->assertJsonPath('data.discount_amount', 100)->assertJsonPath('data.discount_label', 'Discount (10%) - Birthday')->assertJsonPath('data.total', 900);
    // No reason: still made, without the discount
    $this->postJson(RPM_BASE . '/orders', ['discount' => ['type' => 'amount', 'value' => 50, 'reason' => '']] + $body)->assertCreated()->assertJsonPath('data.discount_amount', 0);
    // An amount bigger than the dishes stops at the dishes
    $this->postJson(RPM_BASE . '/orders', ['discount' => ['type' => 'amount', 'value' => 5000, 'reason' => 'Staff meal']] + $body)->assertCreated()->assertJsonPath('data.total', 0);
});

it('never stops the owner, an admin or a cashier login', function () {
    $statuses = [];
    rpmActAs(1);
    $statuses[] = $this->postJson(RPM_BASE . '/tables')->status();
    rpmStaff([], 'admin');
    $statuses[] = $this->postJson(RPM_BASE . '/tables')->status();
    $cashier = new PosCashier();
    $cashier->id = 5;
    $cashier->business_id = 3;

    $request = Illuminate\Http\Request::create('/x', 'POST');
    $request->setUserResolver(fn () => $cashier);
    $answer = (new RequireRestaurantPermission())->handle($request, fn () => response('ok'), 'rst_floor');

    expect($statuses)->toBe([422, 422])->and($answer->getContent())->toBe('ok');
});

it('lists the open takeaways and deliveries, or the orders of one bill', function () {
    Schema::create('settings', function (Blueprint $t) {
        $t->id();
        $t->string('scope_type')->nullable();
        $t->unsignedBigInteger('scope_id')->nullable();
        $t->string('key');
        $t->text('value')->nullable();
        $t->timestamps();
    });
    $row = fn (int $id, string $type, string $status, ?int $bill = null, int $business = 3) => [
        'id' => $id, 'business_id' => $business, 'order_number' => "O{$id}", 'order_type' => $type, 'status' => $status, 'bill_order_id' => $bill,
    ];
    DB::table('restaurant_orders')->insert([
        $row(8, 'takeaway', 'served', 7),
        $row(9, 'delivery', 'ready'),
        $row(10, 'dine_in', 'pending'),
        $row(11, 'takeaway', 'paid', 7),
        $row(12, 'takeaway', 'pending', 7, 4), // another business
    ]);
    rpmStaff(['rst_pos']);

    $open = $this->getJson(RPM_BASE . '/orders?status=unpaid&type=takeaway,delivery')->assertOk()->json('data');
    $bill = $this->getJson(RPM_BASE . '/orders?status=unpaid&bill=7')->assertOk()->json('data');
    $all  = $this->getJson(RPM_BASE . '/orders?type=all')->assertOk()->json('data');

    expect(array_column($open, 'bill_order_id', 'id'))->toBe([9 => null, 8 => 7, 7 => null])
        ->and(array_column($bill, 'id'))->toBe([8, 7])
        ->and($all)->toHaveCount(5);

    $this->postJson(RPM_BASE . '/orders', [
        'order_type' => 'takeaway', 'bill_order_id' => 12, 'items' => [['name' => 'Tea', 'quantity' => 1, 'unit_price' => 100]],
    ])->assertUnprocessable()->assertJsonValidationErrors('bill_order_id');
});
