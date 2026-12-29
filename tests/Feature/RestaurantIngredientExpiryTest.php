<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Pos\Models\PosNotification;
use Modules\Pos\Services\PosNotificationService;
use Modules\Restaurant\Models\Ingredient;
use Modules\Restaurant\Models\IngredientBatch;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Services\IngredientStockService;

// Ingredient expiry dates: per delivery, used first to expire first, to Wastage when they expire.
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

const EXPIRY = '/api/v1/pos/restaurant';

/** The second delivery: 3 kg until $day. */
function exStockIn(float $qty, array $with = []): \Illuminate\Testing\TestResponse
{
    return test()->postJson(EXPIRY . '/ingredients/1/stock-in', ['quantity' => $qty] + $with);
}

function exRow(int $id = 1): array
{
    return collect(test()->getJson(EXPIRY . '/ingredients')->assertOk()->json('data'))->firstWhere('id', $id);
}

/** @return array<string, float> what is left per last day */
function exLeft(): array
{
    return IngredientBatch::where('quantity_remaining', '>', 0)->orderBy('expires_on')->get()
        ->mapWithKeys(fn ($b) => [$b->expires_on->toDateString() => $b->quantity_remaining])->all();
}

function exOrder(): Order
{
    $id = DB::table('restaurant_orders')->insertGetId(['business_id' => 3, 'order_number' => 'A-' . (Order::count() + 1), 'order_type' => 'takeaway', 'status' => 'pending', 'total' => 0]);

    return Order::findOrFail($id);
}

function exCook(int $plates): Order
{
    $order = exOrder();
    $order->items()->create(['menu_item_id' => 1, 'name' => 'Kottu', 'quantity' => $plates, 'unit_price' => 900, 'line_total' => 900 * $plates]);
    app(IngredientStockService::class)->deductForOrder($order);

    return $order;
}

/** Only the ingredient part: the other notifications read tables that are not made here. */
function exSync(): void
{
    (new ReflectionMethod(PosNotificationService::class, 'syncIngredientExpiryNotifications'))->invoke(app(PosNotificationService::class), Business::find(3));
}

function exWaste(): array
{
    return test()->getJson(EXPIRY . '/waste?from=2026-12-01&to=2027-01-31')->assertOk()->json('data');
}

it('keeps a date per delivery, typed or by the ingredient setting', function () {
    exStockIn(3, ['expires_on' => '2027-01-01'])->assertOk();
    exStockIn(4)->assertOk();                                   // 5 days by its setting
    exStockIn(1, ['expires_on' => null])->assertOk();           // cleared on purpose
    exStockIn(1, ['expires_on' => '2026-12-28'])->assertStatus(422)->assertJsonPath('message', 'Cabbage is already expired. Check the date.');

    expect(exLeft())->toBe(['2027-01-01' => 3.0, '2027-01-03' => 4.0]);
    $row = exRow();
    expect($row['quantity'])->toEqual(10)->and($row['expiry_days'])->toBe(5)->and($row['auto_waste_expired'])->toBeTrue()
        ->and($row['batches'][0])->toMatchArray(['quantity' => 3, 'expires_on' => '2027-01-01', 'received_on' => '2026-12-29']);
    expect(exRow(2)['batches'])->toBe([]);
    $this->getJson(EXPIRY . '/ingredients?q=sal')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('today', '2026-12-29');
});

it('dates the first quantity of a new ingredient by its setting', function () {
    $body = ['name' => 'Milk', 'unit' => 'l', 'quantity' => 6, 'expiry_days' => 2, 'auto_waste_expired' => false];
    $this->postJson(EXPIRY . '/ingredients', $body)->assertCreated()->assertJsonPath('data.auto_waste_expired', false);
    expect(exLeft())->toBe(['2026-12-31' => 6.0]);

    // Changing the setting leaves the dates alone; an older app does not send the switch
    $id = Ingredient::where('name', 'Milk')->value('id');
    $this->putJson(EXPIRY . "/ingredients/{$id}", ['name' => 'Milk', 'unit' => 'l', 'expiry_days' => 9])->assertOk();
    expect(exLeft())->toBe(['2026-12-31' => 6.0])->and(Ingredient::find($id)->auto_waste_expired)->toBeFalse();
});

it('cooks with what expires first and puts a cancelled order back where it came from', function () {
    exStockIn(3, ['expires_on' => '2027-01-01']);
    exStockIn(4, ['expires_on' => '2027-01-05']);

    $order = exCook(5);
    expect(exLeft())->toBe(['2027-01-05' => 2.0]);
    app(IngredientStockService::class)->restoreForOrder($order);
    expect(exLeft())->toBe(['2027-01-01' => 3.0, '2027-01-05' => 4.0]);

    $made = exCook(5);
    app(IngredientStockService::class)->restoreForOrder($made, true); // food was made: it stays used
    expect(exLeft())->toBe(['2027-01-05' => 2.0])->and((float) Ingredient::find(1)->quantity)->toBe(4.0);

    exCook(3); // the dated stock, then stock without a date
    expect(exLeft())->toBe([])->and((float) Ingredient::find(1)->quantity)->toBe(1.0);
});

it('moves expired stock to Wastage once, on its last day, with one notification', function () {
    exStockIn(3, ['expires_on' => '2027-01-01']);
    exStockIn(4, ['expires_on' => '2027-01-09']);

    Carbon::setTestNow('2027-01-02 04:00:00'); // still the night of the last day
    expect(exRow()['quantity'])->toEqual(9);
    Carbon::setTestNow('2027-01-03 12:00:00');
    $this->artisan('restaurant:expire-outsourced')->assertSuccessful();
    expect(exRow()['quantity'])->toEqual(6)->and(exLeft())->toBe(['2027-01-09' => 4.0]);

    $waste = exWaste();
    expect($waste)->toHaveCount(1)->and($waste[0])->toMatchArray([
        'source' => 'expired', 'title' => 'Cabbage', 'reason' => 'Expired', 'quantity' => 3, 'unit' => 'kg', 'value' => 750, 'by' => 'System', 'at' => '2027-01-02 05:00:00',
    ]);
    $note = PosNotification::where('type', 'ingredient_expired')->sole();
    expect($note->title)->toBe('Cabbage expired')->and($note->message)->toBe('3 kg Cabbage. Moved to Wastage.');
    $this->getJson(EXPIRY . '/ingredients/1/transactions')->assertOk()->assertJsonFragment(['type_label' => 'Expired']);
});

it('leaves expired stock alone when the switch is off, until it is moved by hand', function () {
    Ingredient::whereKey(1)->update(['auto_waste_expired' => false]);
    exStockIn(3, ['expires_on' => '2027-01-01']);
    $batch = IngredientBatch::sole();
    $this->postJson(EXPIRY . "/ingredients/1/expiry/{$batch->id}/waste")->assertStatus(422);

    Carbon::setTestNow('2027-01-02 12:00:00');
    expect(exRow()['quantity'])->toEqual(5)->and(exWaste())->toBe([]);
    exSync();
    $note = PosNotification::where('type', 'ingredient_check')->sole();
    expect($note->title)->toBe('Cabbage is expired')->and($note->message)->toStartWith('3 kg Cabbage. Still in your stock.');

    $this->postJson(EXPIRY . "/ingredients/2/expiry/{$batch->id}/waste")->assertNotFound();
    foreach ([1, 2] as $_) { // clicked twice: counted once
        $this->postJson(EXPIRY . "/ingredients/1/expiry/{$batch->id}/waste")->assertOk()->assertJsonPath('data.quantity', 2);
    }
    expect(exWaste())->toHaveCount(1)->and(exWaste()[0])->toMatchArray(['source' => 'expired', 'by' => 'Nimal', 'quantity' => 3]);

    exSync();
    expect(PosNotification::where('type', 'ingredient_check')->count())->toBe(0);
});

it('warns two days before, and later for food that only lasts a day', function () {
    exStockIn(3, ['expires_on' => '2027-01-02']);
    $sync = function () {
        exSync();

        return PosNotification::where('type', 'ingredient_expiring')->first()?->message;
    };
    expect($sync())->toBeNull();
    Carbon::setTestNow('2026-12-31 12:00:00');
    expect($sync())->toBe('3 kg Cabbage (last day 2 Jan).');

    IngredientBatch::query()->delete();
    exStockIn(2, ['expires_on' => '2027-01-01']);
    expect($sync())->toBeNull();
});

it('gives stock a date afterwards, and changes or removes one', function () {
    $this->putJson(EXPIRY . '/ingredients/1/expiry', ['dates' => [], 'undated' => ['quantity' => 2.5, 'expires_on' => '2027-01-01']])
        ->assertStatus(422)->assertJsonPath('message', 'Only 2 kg has no date.');
    $this->putJson(EXPIRY . '/ingredients/1/expiry', ['dates' => [], 'undated' => ['quantity' => 1.5, 'expires_on' => '2027-01-01']])->assertOk();
    expect(exLeft())->toBe(['2027-01-01' => 1.5]);

    $id = IngredientBatch::sole()->id;
    $save = fn (?string $day) => $this->putJson(EXPIRY . '/ingredients/1/expiry', ['dates' => [['batch_id' => $id, 'expires_on' => $day]]]);
    $save('2027-01-04')->assertOk();
    $save('2026-12-01')->assertStatus(422);
    expect(exLeft())->toBe(['2027-01-04' => 1.5]);
    $save(null)->assertOk();
    expect(exLeft())->toBe([])->and((float) Ingredient::find(1)->quantity)->toBe(2.0);
    $save('2027-01-04')->assertStatus(422); // used or gone in the meantime
    $this->putJson(EXPIRY . '/ingredients/3/expiry', ['dates' => []])->assertNotFound();
});

it('takes the date from the purchase order, the setting, or what is typed when receiving', function () {
    $body = ['purchase_date' => '2026-12-29', 'status' => 'ordered', 'items' => [
        ['ingredient_id' => 1, 'quantity' => 6, 'unit_cost' => 200, 'expires_on' => '2027-01-08'],
        ['ingredient_id' => 2, 'quantity' => 2, 'unit_cost' => 90],
    ]];
    $this->postJson(EXPIRY . '/purchase-orders', ['items' => [['expires_on' => '2026-12-01'] + $body['items'][0]]] + $body)->assertStatus(422);
    $this->postJson(EXPIRY . '/purchase-orders', ['items' => [['expires_on' => 'soon'] + $body['items'][0]]] + $body)->assertStatus(422);
    $po    = $this->postJson(EXPIRY . '/purchase-orders', $body)->assertCreated()->json('data');
    $lines = array_column($po['items'], 'id', 'ingredient_id');
    expect($po['items'][0])->toMatchArray(['expires_on' => '2027-01-08', 'expiry_days' => 5]);

    $receive = fn (array $line) => $this->postJson(EXPIRY . "/purchase-orders/{$po['id']}/grn", ['received_date' => '2026-12-29', 'payment_method' => 'cash', 'lines' => [$line + ['quantity_received' => 2]]]);
    $receive(['purchase_order_item_id' => $lines[1], 'expires_on' => '2026-12-20'])->assertStatus(422);
    $receive(['purchase_order_item_id' => $lines[1]])->assertCreated();                               // older app: the order's date
    $receive(['purchase_order_item_id' => $lines[1], 'expires_on' => '2027-01-02'])->assertCreated(); // the date on the packet
    $receive(['purchase_order_item_id' => $lines[1], 'expires_on' => null])->assertCreated();         // no date
    $receive(['purchase_order_item_id' => $lines[2]])->assertCreated();

    expect(exLeft())->toBe(['2027-01-02' => 2.0, '2027-01-08' => 2.0])->and((float) Ingredient::find(1)->quantity)->toBe(8.0)
        ->and(exRow()['batches'][0]['grn_number'])->toBe('IGRN-0002');
});

it('follows waste and stock counts', function () {
    exStockIn(3, ['expires_on' => '2027-01-01']);
    exStockIn(4, ['expires_on' => '2027-01-05']);
    $this->postJson(EXPIRY . '/ingredients/1/waste', ['quantity' => 1, 'reason' => 'Spoiled', 'client_ref' => (string) Illuminate\Support\Str::uuid()])->assertOk();
    expect(exLeft())->toBe(['2027-01-01' => 2.0, '2027-01-05' => 4.0]);

    $count = fn (float $n) => $this->postJson(EXPIRY . '/stock-counts', ['client_ref' => (string) Illuminate\Support\Str::uuid(), 'items' => [['ingredient_id' => 1, 'counted' => $n, 'seconds_ago' => 0]]])->assertSuccessful();
    $count(3);
    expect(exLeft())->toBe(['2027-01-05' => 1.0])->and((float) Ingredient::find(1)->quantity)->toBe(3.0);
    $count(0);
    expect(exLeft())->toBe([]);
});
