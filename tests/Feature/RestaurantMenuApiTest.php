<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Restaurant\Models\Menu;
use Modules\Restaurant\Services\MenuSetService;

// Menus (Breakfast, Lunch, Delivery): saving, ownership, and the price an order gets.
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
            $t->string('status')->nullable();
            $t->timestamps();
        });
    }
    Schema::create('restaurant_menu_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->decimal('price', 12, 2)->default(0);
        $t->timestamps();
    });
    (require base_path('Modules/Restaurant/database/migrations/2026_12_21_100000_create_restaurant_menus_tables.php'))->up();

    DB::table('businesses')->insert([
        ['id' => 3, 'user_id' => 1, 'name' => 'Cafe'],
        ['id' => 4, 'user_id' => 2, 'name' => 'Other'],
    ]);
    DB::table('restaurant_menu_items')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Rice', 'price' => 500],
        ['id' => 2, 'business_id' => 3, 'name' => 'Tea', 'price' => 100],
        ['id' => 9, 'business_id' => 4, 'name' => 'Foreign', 'price' => 50],
    ]);

    $user = new User();
    $user->id = 1;
    $this->actingAs($user, 'sanctum');
    $this->withHeader('X-Business-Id', '3');
});

function rmnBody(array $over = []): array
{
    return $over + [
        'name' => 'Delivery', 'days' => [1, 2, 3], 'start_time' => '18:00', 'end_time' => '02:00',
        'order_types' => ['delivery'], 'items' => [['id' => 2, 'price' => null], ['id' => 1, 'price' => 650]],
    ];
}

function rmnUrl(string $path = ''): string
{
    return '/api/v1/pos/restaurant/menus' . $path;
}

it('has every route the desktop app calls', function () {
    foreach (['index', 'choices', 'store', 'update', 'active', 'duplicate', 'reorder', 'destroy'] as $name) {
        expect(Route::has("api.api.restaurant.menus.$name"))->toBeTrue();
    }
});

it('saves a menu and keeps the item order and prices', function () {
    $this->postJson(rmnUrl(), rmnBody())->assertCreated();

    $this->getJson(rmnUrl())->assertOk()
        ->assertJsonPath('data.0.items', [['id' => 2, 'price' => null], ['id' => 1, 'price' => 650]])
        ->assertJsonPath('data.0.days', [1, 2, 3])
        ->assertJsonPath('data.0.start_time', '18:00');
});

it('stores all seven days as every day', function () {
    $this->postJson(rmnUrl(), rmnBody(['days' => [1, 2, 3, 4, 5, 6, 7]]))->assertCreated()->assertJsonPath('data.days', null);
});

it('rejects bad input', function (array $over, string $field) {
    $this->postJson(rmnUrl(), rmnBody($over))->assertStatus(422)->assertJsonValidationErrors($field);
    expect(Menu::count())->toBe(0);
})->with([
    'item of another business' => [['items' => [['id' => 9]]], 'items'],
    'no items'                 => [['items' => []], 'items'],
    'only a start time'        => [['end_time' => null], 'end_time'],
    'same start and end'       => [['end_time' => '18:00'], 'end_time'],
    'no order type'            => [['order_types' => []], 'order_types'],
    'price of zero'            => [['items' => [['id' => 1, 'price' => 0]]], 'items.0.price'],
]);

it('updates, switches off, duplicates, reorders and deletes', function () {
    $a = $this->postJson(rmnUrl(), rmnBody())->json('data.id');
    $this->putJson(rmnUrl("/$a"), rmnBody(['name' => 'Night', 'items' => [['id' => 1, 'price' => null]]]))
        ->assertOk()->assertJsonPath('data.name', 'Night')->assertJsonCount(1, 'data.items');

    $b = $this->postJson(rmnUrl("/$a/duplicate"))->assertCreated()
        ->assertJsonPath('data.name', 'Night copy')->assertJsonPath('data.is_active', false)
        ->assertJsonCount(1, 'data.items')->json('data.id');

    $this->patchJson(rmnUrl("/$a/active"), ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->postJson(rmnUrl('/reorder'), ['ids' => [$b, $a]])->assertOk();
    expect($this->getJson(rmnUrl())->json('data.*.id'))->toBe([$b, $a]);

    $this->deleteJson(rmnUrl("/$a"))->assertOk();
    expect(Menu::count())->toBe(1)->and(DB::table('restaurant_menu_items')->count())->toBe(3);
});

it('hides menus of another business', function () {
    $id = Menu::create(['business_id' => 4, 'name' => 'Theirs', 'order_types' => ['dine_in']])->id;

    $this->putJson(rmnUrl("/$id"), rmnBody())->assertNotFound();
    $this->patchJson(rmnUrl("/$id/active"), ['is_active' => false])->assertNotFound();
    $this->postJson(rmnUrl("/$id/duplicate"))->assertNotFound();
    $this->deleteJson(rmnUrl("/$id"))->assertNotFound();
    $this->getJson(rmnUrl())->assertJsonCount(0, 'data');
});

it('prices a dish from the menu, not from the till', function () {
    $id    = $this->postJson(rmnUrl(), rmnBody())->json('data.id');
    $price = fn (int $item, string $type = 'delivery', int $business = 3) => app(MenuSetService::class)->priceFor($business, $id, $item, $type, 'Dish');

    expect($price(1))->toBe(650.0)->and($price(2))->toBe(100.0);
    expect(fn () => $price(9))->toThrow(ValidationException::class);
    expect(fn () => $price(1, 'dine_in'))->toThrow(ValidationException::class);
    expect(fn () => $price(1, 'delivery', 4))->toThrow(ValidationException::class);
});

it('gives the POS its menus, dishes without a category, and the item picker', function () {
    Schema::disableForeignKeyConstraints();
    Schema::drop('restaurant_menu_entries');
    Schema::drop('restaurant_menus');
    Schema::drop('restaurant_menu_items');
    foreach ([
        '2026_06_18_400100_create_restaurant_menu_categories_table',
        '2026_06_18_400200_create_restaurant_menu_items_table',
        '2026_06_18_400300_create_restaurant_tables_table',
        '2026_06_27_200000_create_restaurant_menu_item_categories_table',
        '2026_12_21_100000_create_restaurant_menus_tables',
    ] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }
    Schema::table('restaurant_menu_items', function (Blueprint $t) {
        $t->unsignedBigInteger('file_manager_file_id')->nullable();
        $t->json('option_groups')->nullable();
    });
    DB::table('restaurant_menu_categories')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Mains']);
    DB::table('restaurant_menu_items')->insert([
        ['id' => 1, 'business_id' => 3, 'menu_category_id' => 1, 'name' => 'Rice', 'price' => 500, 'is_available' => true],
        ['id' => 2, 'business_id' => 3, 'menu_category_id' => null, 'name' => 'Tea', 'price' => 100, 'is_available' => true],
        ['id' => 3, 'business_id' => 3, 'menu_category_id' => 1, 'name' => 'Sold out', 'price' => 100, 'is_available' => false],
    ]);
    DB::table('restaurant_menu_item_categories')->insert(['menu_item_id' => 1, 'menu_category_id' => 1]);
    $this->mock(\Modules\Restaurant\Services\RestaurantSettingsService::class, function ($m) {
        $m->shouldReceive('get')->andReturn(['service_charge' => []]);
        $m->shouldReceive('snapshotFor')->andReturn(['tax_lines' => []]);
        $m->shouldReceive('stations')->andReturn([]);
        $m->shouldReceive('customerCopy', 'billPrint', 'kitchenPrint')->andReturn('ask');
    });
    Schema::create('settings', function (Blueprint $t) {
        $t->id();
        $t->string('scope_type');
        $t->unsignedBigInteger('scope_id');
        $t->string('key');
        $t->text('value')->nullable();
        $t->string('value_type')->default('string');
        $t->timestamps();
    });
    // Who can be picked as the waiter
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });
    Schema::create('pos_cashiers', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->boolean('is_active');
    });
    Schema::table('business_members', function (Blueprint $t) {
        $t->string('role')->nullable();
        $t->json('permissions')->nullable();
        $t->timestamp('deactivated_at')->nullable();
    });
    Schema::table('hr_employees', fn (Blueprint $t) => $t->string('full_name')->nullable());
    DB::table('users')->insert([['id' => 1, 'name' => 'Owner'], ['id' => 5, 'name' => 'Kamal'], ['id' => 6, 'name' => 'Cook'], ['id' => 7, 'name' => 'Left']]);
    DB::table('business_members')->insert([
        ['business_id' => 3, 'user_id' => 5, 'status' => 'active', 'role' => 'staff', 'permissions' => '["rst_pos"]', 'deactivated_at' => null],
        ['business_id' => 3, 'user_id' => 6, 'status' => 'active', 'role' => 'staff', 'permissions' => '["rst_kitchen"]', 'deactivated_at' => null],
        ['business_id' => 3, 'user_id' => 7, 'status' => 'active', 'role' => 'staff', 'permissions' => '["rst_pos"]', 'deactivated_at' => now()],
    ]);
    DB::table('pos_cashiers')->insert([['business_id' => 3, 'name' => 'Till 1', 'is_active' => 1], ['business_id' => 3, 'name' => 'Old till', 'is_active' => 0]]);
    DB::table('hr_employees')->insert([['business_id' => 3, 'full_name' => 'Amal'], ['business_id' => 3, 'full_name' => 'kamal'], ['business_id' => 4, 'full_name' => 'Foreign']]);
    $bootstrap = '/api/v1/pos/restaurant/orders/bootstrap';

    $this->getJson($bootstrap)->assertOk()
        ->assertJsonPath('data.categories.0.items.*.name', ['Rice'])
        ->assertJsonPath('data.waiters', ['Amal', 'Kamal', 'Owner', 'Till 1'])
        ->assertJsonPath('data.menus', [])->assertJsonPath('data.loose_items', []);

    $this->postJson(rmnUrl(), rmnBody())->assertCreated();
    $this->getJson($bootstrap)->assertOk()
        ->assertJsonPath('data.menus.0.items.1', ['id' => 1, 'price' => 650])
        ->assertJsonPath('data.loose_items.0.name', 'Tea');

    $this->getJson(rmnUrl('/choices'))->assertOk()
        ->assertJsonCount(3, 'data.items')
        ->assertJsonPath('data.categories', [['id' => 1, 'name' => 'Mains']])
        ->assertJsonPath('data.items.*.name', fn ($n) => in_array('Sold out', $n, true));
});
