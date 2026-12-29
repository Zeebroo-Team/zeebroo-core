<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Pos\Models\PosNotification;
use Modules\Pos\Services\PosNotificationService;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OutsourceBatch;
use Modules\Restaurant\Services\OrderService;

// Outsourced dishes (bought ready made): GRNs, batches, the kitchen, expiry, returns.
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
    DB::table('suppliers')->insert([['id' => 7, 'business_id' => 3, 'name' => 'Bakery'], ['id' => 8, 'business_id' => 4, 'name' => 'Foreign']]);
    DB::table('restaurant_menu_items')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Rolls', 'price' => 100, 'is_outsourced' => true, 'send_to_kitchen' => false, 'outsource_expiry_days' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => 'Kottu', 'price' => 900, 'is_outsourced' => false, 'send_to_kitchen' => true, 'outsource_expiry_days' => null],
    ]);

    $this->actingAs(User::find(1), 'sanctum');
    $this->withHeader('X-Business-Id', '3');
});

afterEach(fn () => Carbon::setTestNow());

const OUT = '/api/v1/pos/restaurant';

function outGrn(float $qty, float $cost = 60, ?string $expires = null, array $over = []): GoodsReceiveNote
{
    $id = test()->postJson(OUT . '/outsource/grns', $over + [
        'received_date' => now()->toDateString(), 'payment_method' => 'credit',
        'items' => [['menu_item_id' => 1, 'quantity' => $qty, 'unit_cost' => $cost, 'expires_on' => $expires]],
    ])->assertCreated()->json('data.id');

    return GoodsReceiveNote::findOrFail($id);
}

function outOrder(array $lines): Order
{
    $id = test()->postJson(OUT . '/orders', ['order_type' => 'takeaway', 'items' => array_map(fn ($l) => [
        'menu_item_id' => $l[0], 'name' => $l[0] === 1 ? 'Rolls' : 'Kottu', 'quantity' => $l[1], 'unit_price' => 100,
    ], $lines)])->assertCreated()->json('data.id');

    return Order::findOrFail($id);
}

function outStock(): float
{
    return (float) MenuItem::find(1)->outsource_stock;
}

function outWaste(string $from = '2026-12-01', string $to = '2027-01-31'): array
{
    return test()->getJson(OUT . "/waste?from={$from}&to={$to}")->assertOk()->json('data');
}

it('receives a GRN to pay later, listed with the other GRNs and owed to the supplier', function () {
    $grn = outGrn(20, 60, '2026-12-30', ['supplier_id' => 7]);

    expect(outStock())->toBe(20.0)->and((float) $grn->total)->toBe(1200.0);
    $row = $this->getJson('/api/v1/pos/grns')->assertOk()->json('data.0');
    expect($row)->toMatchArray(['is_outsourced' => true, 'supplier_name' => 'Bakery', 'payment_status' => 'pending', 'amount_outstanding' => 1200]);
    $line = $this->getJson("/api/v1/pos/grns/{$grn->id}")->assertOk()->json('data.items.0');
    expect($line)->toMatchArray(['product_name' => 'Rolls', 'expires_on' => '2026-12-30', 'quantity_received' => 20]);
    $this->getJson('/api/v1/pos/grns?kind=outsource')->assertOk()->assertJsonCount(1, 'data');
    DB::table('goods_receive_notes')->update(['kind' => null]);
    $this->getJson('/api/v1/pos/grns?kind=outsource')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(OUT . '/outsource/items')->assertOk()
        ->assertJsonPath('data.items.0.stock', 20)->assertJsonPath('data.items.0.last_cost', 60)->assertJsonCount(1, 'data.items');
});

it('lists the outsourced GRNs with filters and what is left to pay', function () {
    DB::table('accounts')->insert(['id' => 1]);
    $old = outGrn(10, 50, null, ['supplier_id' => 7, 'received_date' => '2026-12-01', 'reference' => 'INV-77']);
    $new = outGrn(4, 25);
    $bad = outGrn(1, 999);
    $bad->update(['approval_status' => 'rejected']);
    DB::table('goods_receive_notes')->insert(['business_id' => 3, 'grn_number' => 'PRODUCT', 'received_date' => '2026-12-29', 'total' => 5, 'subtotal' => 5]);
    $list = fn (string $query = '') => test()->getJson(OUT . '/outsource/grns?' . $query)->assertOk();
    $ids  = fn (string $query) => array_column($list($query)->json('data'), 'id');

    $list()->assertJsonPath('meta.count', 3)->assertJsonPath('meta.total', 600)->assertJsonPath('meta.outstanding', 600)
        ->assertJsonPath('data.2.items.0', ['name' => 'Rolls', 'quantity' => 10])->assertJsonPath('data.2.supplier_name', 'Bakery');
    expect($ids('q=INV-77'))->toBe([$old->id])->and($ids('q=bakery'))->toBe([$old->id])->and($ids('q=rolls'))->toHaveCount(3)
        ->and($ids('supplier_id=7'))->toBe([$old->id])->and($ids('from=2026-12-29&to=2026-12-29'))->toBe([$bad->id, $new->id])
        ->and($ids('payment=due'))->toBe([$new->id, $old->id])->and($ids('payment=paid'))->toBe([])->and($ids('page=2'))->toBe([]);

    DB::table('ledger_transactions')->insert(['business_id' => 3, 'transactionable_type' => $old->getMorphClass(), 'transactionable_id' => $old->id,
        'amount' => 200, 'user_id' => 1, 'currency' => 'LKR', 'occurrence_date' => '2026-12-29']);
    expect($ids('payment=partial'))->toBe([$old->id])->and($list('payment=partial')->json('meta.outstanding'))->toEqual(300);
    $this->getJson('/api/v1/pos/grns?kind=product')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.grn_number', 'PRODUCT');
});

it('only receives outsourced dishes, from suppliers of this business', function () {
    $body = ['received_date' => '2026-12-29', 'payment_method' => 'credit'];
    $this->postJson(OUT . '/outsource/grns', $body + ['items' => [['menu_item_id' => 2, 'quantity' => 1, 'unit_cost' => 1]]])
        ->assertStatus(422)->assertJsonPath('errors.items.0', 'Kottu is not an outsourced item.');
    $this->postJson(OUT . '/outsource/grns', $body + ['supplier_id' => 8, 'items' => [['menu_item_id' => 1, 'quantity' => 1, 'unit_cost' => 1]]])
        ->assertStatus(422)->assertJsonValidationErrors('supplier_id');
    expect(GoodsReceiveNote::count())->toBe(0);
});

it('waits for the approval before the stock comes in', function () {
    DB::table('grn_permission_settings')->insert(['business_id' => 3, 'approval_mode' => 'approval_processing']);
    $grn = outGrn(10);
    expect($grn->approval_status)->toBe('pending')->and(outStock())->toBe(0.0);
    app(\Modules\Purchase\Services\GoodsReceiveNoteService::class)->approveGrn($grn);
    expect(outStock())->toBe(10.0);
});

it('sells the batch that expires first, keeps it from the kitchen and saves its cost', function () {
    outGrn(5, 70, '2027-01-05');
    outGrn(5, 50, '2026-12-30');
    $order = outOrder([[1, 6], [2, 1]]);

    [$rolls, $kottu] = $order->items()->orderBy('id')->get()->all();
    expect($rolls->no_kitchen)->toBeTrue()->and($rolls->status)->toBe('served')->and((float) $rolls->food_cost)->toBe(320.0)
        ->and($kottu->no_kitchen)->toBeFalse()->and($kottu->status)->toBe('pending')
        ->and($order->status)->toBe('pending')->and(outStock())->toBe(4.0)
        ->and(OutsourceBatch::orderBy('id')->pluck('quantity_remaining')->all())->toBe([4.0, 0.0]);

    // Only outsourced food: nothing to wait for, and serving keeps the cost
    $only = outOrder([[1, 1]]);
    expect($only->status)->toBe('served')->and((float) $only->items()->first()->food_cost)->toBe(70.0);
});

it('sends an outsourced dish to the kitchen when that is on', function () {
    MenuItem::find(1)->update(['send_to_kitchen' => true]);
    $line = outOrder([[1, 1]])->items()->first();
    expect($line->no_kitchen)->toBeFalse()->and($line->status)->toBe('pending');
});

it('sells below zero until the GRN is entered, or refuses when that is off', function () {
    $order = outOrder([[1, 3]]);
    expect(outStock())->toBe(-3.0);
    outGrn(10);
    expect(outStock())->toBe(7.0)->and(OutsourceBatch::first()->quantity_remaining)->toBe(7.0);
    app(OrderService::class)->cancel($order, false); // sold before the batch existed, still comes back
    expect(outStock())->toBe(10.0)->and(OutsourceBatch::first()->quantity_remaining)->toBe(10.0);

    MenuItem::find(1)->update(['outsource_oversell' => false]);
    $line = ['order_type' => 'takeaway', 'items' => [['menu_item_id' => 1, 'name' => 'Rolls', 'quantity' => 11, 'unit_price' => 100]]];
    $this->postJson(OUT . '/orders', $line)->assertStatus(422)->assertJsonPath('errors.items.0', 'Only 10 x Rolls left in stock.');
    expect(outStock())->toBe(10.0)->and(Order::count())->toBe(1);
});

it('puts stock back on a cancel or removal, or in Wastage when the food was thrown away', function () {
    outGrn(10, 60);
    $order = outOrder([[1, 4], [2, 1]]);
    $svc   = app(OrderService::class);
    $svc->removeItem($order, $order->items()->first(), ['quantity' => 1]);
    expect(outStock())->toBe(7.0)->and((float) $order->items()->first()->food_cost)->toBe(180.0);
    $svc->cancel($order->refresh(), false);
    expect(outStock())->toBe(10.0)->and(outWaste())->toBe([]);

    $svc->cancel(outOrder([[1, 2]]), true);
    $waste = outWaste();
    expect(outStock())->toBe(8.0)->and($waste)->toHaveCount(1)
        ->and($waste[0])->toMatchArray(['source' => 'cancelled', 'value' => 120, 'quantity' => 2]);
    $this->getJson(OUT . "/waste/{$waste[0]['id']}")->assertOk()->assertJsonPath('data.lines.0.name', 'Rolls')->assertJsonPath('data.order.type', 'takeaway');
});

it('moves expired food to Wastage at the end of its last day and tells the owner', function () {
    outGrn(10, 60, '2026-12-30');
    outOrder([[1, 4]]);

    Carbon::setTestNow('2026-12-31 04:59:00'); // still the night of the 30th
    expect(outWaste())->toBe([])->and(outStock())->toBe(6.0);

    Carbon::setTestNow('2027-01-01 09:00:00'); // nobody looked for a day
    $this->artisan('restaurant:expire-outsourced')->assertSuccessful();
    expect(outStock())->toBe(0.0);
    $waste = outWaste('2026-12-31', '2026-12-31'); // on the day it expired
    expect($waste)->toHaveCount(1)->and($waste[0])->toMatchArray(['source' => 'expired', 'reason' => 'Expired', 'title' => 'Rolls', 'quantity' => 6, 'value' => 360]);
    $note = PosNotification::where('type', 'outsource_expired')->sole();
    expect($note->title)->toBe('Rolls expired')->and($note->message)->toBe('6 x Rolls. Moved to Wastage.');
    $this->artisan('restaurant:expire-outsourced');
    expect(outWaste())->toHaveCount(1)->and(PosNotification::where('type', 'outsource_expired')->count())->toBe(1);
});

it('warns about low stock and the last day', function () {
    MenuItem::find(1)->update(['outsource_low_stock' => 10]);
    outGrn(8, 60, '2026-12-30');
    $sync = function () {
        \Illuminate\Support\Facades\Cache::flush();
        $m = new ReflectionMethod(PosNotificationService::class, 'syncOutsourcedDishNotifications');
        $m->invoke(app(PosNotificationService::class), Business::find(3));

        return PosNotification::orderBy('type')->pluck('message', 'type')->all();
    };
    expect($sync())->toBe(['outsource_low' => 'Rolls: 8 left.']);
    Carbon::setTestNow('2026-12-30 08:00:00');
    expect($sync())->toBe(['outsource_expiring' => '8 x Rolls (last day today).', 'outsource_low' => 'Rolls: 8 left.']);
    outGrn(20, 60, '2027-01-05');
    outOrder([[1, 8]]);
    expect($sync())->toBe([]);
});

it('returns unsold and expired food: less to pay, and no longer waste', function () {
    $grn  = outGrn(10, 60, '2026-12-30');
    $line = $grn->items()->first()->id;
    outOrder([[1, 3]]);
    $back = fn (float $q) => $this->postJson(OUT . "/outsource/grns/{$grn->id}/return", ['items' => [['id' => $line, 'quantity' => $q]]]);

    $back(8)->assertStatus(422)->assertJsonPath('errors.items.0', 'Only 7 x Rolls can be returned.');
    $back(2)->assertOk()->assertJsonPath('data.total', 480)->assertJsonPath('data.outstanding', 480);
    expect(outStock())->toBe(5.0);

    Carbon::setTestNow('2026-12-31 08:00:00');
    expect(outWaste())->toHaveCount(1);
    $this->getJson(OUT . "/outsource/grns/{$grn->id}/returnable")->assertOk()->assertJsonPath('data.0.returnable', 5);
    $back(4)->assertOk()->assertJsonPath('data.total', 240)->assertJsonPath('data.returned_total', 360);
    expect(outStock())->toBe(0.0)->and(outWaste()[0]['quantity'])->toEqual(1);
    $back(1)->assertOk();
    expect(outWaste())->toBe([]);
    $back(1)->assertStatus(422);
});

it('records waste by hand once, never more than there is', function () {
    outGrn(5, 60);
    $send = fn (float $q, string $ref) => $this->postJson(OUT . '/outsource/items/1/waste', ['quantity' => $q, 'reason' => 'Dropped', 'client_ref' => $ref]);
    $send(6, 'a')->assertStatus(422);
    $send(2, 'b')->assertOk()->assertJsonPath('data.stock', 3);
    $send(2, 'b')->assertOk()->assertJsonPath('data.stock', 3);
    expect(outWaste())->toHaveCount(1)->and(outWaste()[0])->toMatchArray(['source' => 'manual', 'reason' => 'Dropped', 'by' => 'Nimal', 'value' => 120]);
});

it('sells a dish without counting it when stock tracking is off', function () {
    outGrn(10, 60, '2026-12-30');
    $this->putJson(OUT . '/menu-items/1', ['name' => 'Rolls', 'price' => 100, 'outsource_track_stock' => false])
        ->assertOk()->assertJsonPath('data.outsource_stock', null)->assertJsonPath('data.is_outsourced', true);
    $line = outOrder([[1, 2]])->items()->first();
    expect(outStock())->toBe(0.0)->and((float) $line->food_cost)->toBe(120.0)->and($line->no_kitchen)->toBeTrue();
    Carbon::setTestNow('2027-01-02 12:00:00');
    expect(outWaste())->toBe([]); // what was left when it was turned off does not expire
});

it('counts an outsourced dish inside a combo', function () {
    outGrn(5, 60);
    DB::table('restaurant_menu_items')->insert(['id' => 5, 'business_id' => 3, 'name' => 'Meal', 'price' => 950, 'combo_groups' => json_encode([
        ['id' => 'a', 'name' => 'Main', 'choices' => [['menu_item_id' => 2, 'price' => 0]]],
        ['id' => 'b', 'name' => 'Side', 'choices' => [['menu_item_id' => 1, 'price' => 0]]],
    ])]);
    $order = $this->postJson(OUT . '/orders', ['order_type' => 'takeaway', 'items' => [
        ['menu_item_id' => 5, 'name' => 'Meal', 'quantity' => 2, 'unit_price' => 950, 'combo_picks' => []],
    ]])->assertCreated()->json('data');
    expect($order['status'])->toBe('pending')->and($order['items'][0]['status'])->toBe('pending')
        ->and(array_column($order['items'][0]['combo_items'], 'no_kitchen', 'name'))->toEqual(['Kottu' => false, 'Rolls' => true])
        ->and(outStock())->toBe(3.0);
    app(OrderService::class)->cancel(Order::find($order['id']), false);
    expect(outStock())->toBe(5.0);
});
