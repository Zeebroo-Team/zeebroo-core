<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Restaurant lists a page at a time. Older apps send no per_page and must see no difference.
beforeEach(function () {
    Carbon::setTestNow('2026-12-29 12:00:00');
    $this->withoutMiddleware(\Modules\Pos\Http\Middleware\EnsureSubscriptionSettled::class);
    Schema::disableForeignKeyConstraints();
    foreach ([
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'Modules/Business/database/migrations/2026_04_30_103500_create_businesses_table.php',
        'Modules/Business/database/migrations/2026_05_02_120000_create_branches_table.php',
        'Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php',
        'Modules/FileManager/database/migrations/2026_05_17_100000_create_file_manager_folders_table.php',
        'Modules/FileManager/database/migrations/2026_05_17_100100_create_file_manager_files_table.php',
        'Modules/Transaction/database/migrations/2026_05_27_090000_create_ledger_transactions_table.php',
    ] as $file) {
        (require base_path($file))->up();
    }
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
    Schema::create('accounts', fn (Blueprint $t) => $t->id());
    Schema::create('products', fn (Blueprint $t) => $t->id());
    Schema::create('pos_sales', fn (Blueprint $t) => $t->id());
    foreach (['Purchase' => '', 'Restaurant' => ''] as $module => $_) {
        foreach (collect(glob(base_path("Modules/{$module}/database/migrations/*.php")))->sort() as $file) {
            if (! str_contains($file, 'backfill') && ! str_contains($file, 'supplier_categor') && ! str_contains($file, 'add_served')) {
                (require $file)->up();
            }
        }
    }
    foreach ([...glob(base_path('Modules/AutomationEditor/database/migrations/*.php')),
        base_path('database/migrations/2026_04_30_082010_create_permission_tables.php'),
        ...glob(base_path('Modules/Pos/database/migrations/*pos_notifications_table.php'))] as $file) {
        (require $file)->up();
    }

    DB::table('users')->insert(['id' => 1, 'name' => 'Nimal', 'email' => 'n@example.com', 'password' => 'x']);
    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Cafe', 'category' => 'x'], ['id' => 4, 'user_id' => 2, 'name' => 'Other', 'category' => 'x']]);
    DB::table('restaurant_menu_items')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Kottu', 'price' => 900]);
    DB::table('restaurant_ingredients')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Cabbage', 'unit' => 'kg', 'quantity' => 2, 'cost_per_unit' => 250, 'expiry_days' => 5],
        ['id' => 2, 'business_id' => 3, 'name' => 'Salt', 'unit' => 'kg', 'quantity' => 1, 'cost_per_unit' => 100, 'expiry_days' => null],
        ['id' => 3, 'business_id' => 4, 'name' => 'Foreign', 'unit' => 'kg', 'quantity' => 1, 'cost_per_unit' => 1, 'expiry_days' => null],
    ]);
    DB::table('restaurant_recipe_ingredients')->insert(['menu_item_id' => 1, 'ingredient_id' => 1, 'quantity_required' => 1]);

    $this->actingAs(User::find(1), 'sanctum');
    $this->withHeader('X-Business-Id', '3');
});

afterEach(fn () => Carbon::setTestNow());

const PAGING = '/api/v1/pos/restaurant';

/** The same row many times, with its number in $n. */
function pgRows(string $table, int $count, Closure $row): void
{
    foreach (array_chunk(range(1, $count), 50) as $part) {
        DB::table($table)->insert(array_map(fn (int $n) => $row($n) + ['created_at' => now(), 'updated_at' => now()], $part));
    }
}

function pgOrders(int $count, string $status = 'pending', int $business = 3): void
{
    static $no = 0;
    pgRows('restaurant_orders', $count, function () use (&$no, $status, $business) {
        $no++;

        return ['business_id' => $business, 'order_number' => "PG-{$no}", 'order_type' => 'takeaway', 'status' => $status, 'subtotal' => 100, 'total' => 100];
    });
}

/** Asks for the second page of 20, a page past the end, and a size that is not on offer. */
function pgCheck(string $url, int $total, int $old): void
{
    $get  = fn (string $q) => test()->getJson(PAGING . $url . (str_contains($url, '?') ? '&' : '?') . $q);
    $last = (int) ceil($total / 20);
    $ids  = [];
    foreach (range(1, $last) as $page) {
        $res = $get("per_page=20&page={$page}")->assertOk()->assertJsonPath('meta.total', $total)->assertJsonPath('meta.current_page', $page)
            ->assertJsonPath('meta.last_page', $last)->assertJsonPath('meta.per_page', 20);
        array_push($ids, ...array_column($res->json('data'), 'id'));
    }
    expect($ids)->toHaveCount($total)->and(array_unique($ids))->toHaveCount($total);

    $get('per_page=20&page=99')->assertOk()->assertJsonPath('meta.current_page', $last)->assertJsonCount($total - 20 * ($last - 1), 'data');
    $get('page=1')->assertOk()->assertJsonCount($old, 'data');
    $get('page=99')->assertOk()->assertJsonCount(0, 'data');
}

it('pages the orders, menu items, reservations and ingredient purchase orders', function () {
    pgOrders(45, 'paid');
    pgOrders(5, 'paid', 4);
    pgCheck('/orders', 45, 25);

    pgRows('restaurant_menu_items', 44, fn ($n) => ['business_id' => 3, 'name' => 'Same name', 'price' => $n]);
    pgCheck('/menu-items', 45, 25);

    pgRows('restaurant_reservations', 45, fn ($n) => ['business_id' => 3, 'customer_name' => "Guest {$n}", 'party_size' => 2, 'reserved_at' => '2026-12-30 19:00:00', 'status' => 'pending']);
    pgCheck('/reservations', 45, 30);
    $this->getJson(PAGING . '/reservations?per_page=20&page=99')->assertJsonPath('status_counts.pending', 45);

    pgRows('restaurant_ingredient_purchase_orders', 45, fn ($n) => ['business_id' => 3, 'po_number' => "IPO-{$n}", 'purchase_date' => '2026-12-29', 'status' => 'draft']);
    pgCheck('/purchase-orders', 45, 25);

    foreach (['menu-items', 'reservations', 'purchase-orders', 'ingredients/1/transactions'] as $list) {
        $this->getJson(PAGING . "/{$list}?per_page=7")->assertStatus(422);
    }
});

it('pages the stock history of one ingredient', function () {
    pgRows('restaurant_stock_transactions', 45, fn ($n) => ['business_id' => 3, 'ingredient_id' => 1, 'type' => 'purchase', 'quantity_change' => 1, 'quantity_after' => $n]);
    $get = fn (string $q) => $this->getJson(PAGING . "/ingredients/1/transactions?{$q}")->assertOk();

    $get('per_page=20&page=3')->assertJsonCount(5, 'data')->assertJsonPath('total', 45)->assertJsonPath('last_page', 3)->assertJsonPath('per_page', 20);
    $get('per_page=20&page=9')->assertJsonCount(5, 'data')->assertJsonPath('current_page', 3);
    $get('page=1')->assertJsonCount(30, 'data');
});

it('pages the wastage list, with the tiles for all of it', function () {
    DB::table('restaurant_ingredients')->where('id', 2)->update(['quantity' => 500]);
    foreach (range(1, 23) as $n) {
        Carbon::setTestNow(Carbon::parse('2026-12-29 12:00:00')->addMinutes($n));
        $this->postJson(PAGING . '/ingredients/2/waste', ['quantity' => 1, 'reason' => 'Expired', 'client_ref' => (string) Str::uuid()])->assertOk();
    }
    $get = fn (string $q) => $this->getJson(PAGING . "/waste?from=2026-12-01&to=2026-12-31&{$q}")->assertOk();

    $two = $get('per_page=20&page=2')->assertJsonCount(3, 'data')->assertJsonPath('meta', ['page' => 2, 'pages' => 2, 'total' => 23, 'per_page' => 20]);
    $old = $get('')->assertJsonCount(23, 'data')->assertJsonPath('meta.per_page', 30);
    expect($two->json('tiles'))->toEqual($old->json('tiles'));
});

it('pages the outsourced GRNs, with the totals for all of them', function () {
    pgRows('goods_receive_notes', 55, fn ($n) => ['business_id' => 3, 'kind' => 'outsource', 'grn_number' => "OG-{$n}", 'received_date' => '2026-12-29', 'subtotal' => 10, 'total' => 10]);
    $get = fn (string $q) => $this->getJson(PAGING . "/outsource/grns?{$q}")->assertOk();

    $get('per_page=20&page=3')->assertJsonCount(15, 'data')->assertJsonPath('meta.pages', 3)->assertJsonPath('meta.per_page', 20)
        ->assertJsonPath('meta.count', 55)->assertJsonPath('meta.total', 550);
    $get('per_page=20&page=9')->assertJsonCount(15, 'data')->assertJsonPath('meta.page', 3);
    // An older app keeps asking for the next page until it has them all
    $get('page=2')->assertJsonCount(5, 'data');
    $get('page=3')->assertJsonCount(0, 'data');
});

it('gives the kitchen every open order, not only the newest 100', function () {
    pgOrders(130);
    pgOrders(4, 'served');
    pgOrders(3, 'pending', 4);

    $kitchen = $this->getJson(PAGING . '/orders?status=open&per_page=100&stations=1')->assertOk()
        ->assertJsonCount(130, 'data')->assertJsonPath('meta.total', 130)->assertJsonPath('meta.last_page', 1);
    expect(min($kitchen->json('data.*.id')))->toBe((int) DB::table('restaurant_orders')->where('business_id', 3)->where('status', 'pending')->min('id'));

    // The orders list itself still comes a page at a time
    $this->getJson(PAGING . '/orders?status=open&per_page=100')->assertJsonCount(100, 'data')->assertJsonPath('meta.last_page', 2);
});

it('answers the kitchen when nothing is open', function () {
    $this->getJson(PAGING . '/orders?status=open&per_page=100&stations=1')->assertOk()->assertJsonCount(0, 'data');
});
