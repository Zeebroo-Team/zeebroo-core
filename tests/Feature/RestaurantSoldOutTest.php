<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Sold out: a dish that ran out is marked for every till, and comes back by itself or by hand.
beforeEach(function () {
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->string('logo_path')->nullable();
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
    Schema::disableForeignKeyConstraints();
    foreach ([
        '2026_06_18_400100_create_restaurant_menu_categories_table',
        '2026_06_18_400200_create_restaurant_menu_items_table',
        '2026_06_27_200000_create_restaurant_menu_item_categories_table',
        '2026_12_24_150000_add_sold_out_to_restaurant_menu_items',
    ] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }
    Schema::table('restaurant_menu_items', function (Blueprint $t) {
        $t->unsignedBigInteger('file_manager_file_id')->nullable();
        $t->json('option_groups')->nullable();
        $t->json('combo_groups')->nullable();
        $t->boolean('is_outsourced')->default(false);
        $t->boolean('outsource_track_stock')->default(true);
        $t->decimal('outsource_stock', 12, 3)->default(0);
    });
    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Cafe'], ['id' => 4, 'user_id' => 2, 'name' => 'Other']]);
    DB::table('restaurant_menu_categories')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Mains']);
    DB::table('restaurant_menu_items')->insert([
        ['id' => 1, 'business_id' => 3, 'menu_category_id' => 1, 'name' => 'Rice', 'price' => 500, 'is_available' => true],
        ['id' => 2, 'business_id' => 3, 'menu_category_id' => null, 'name' => 'Tea', 'price' => 100, 'is_available' => true],
        ['id' => 3, 'business_id' => 3, 'menu_category_id' => 1, 'name' => 'Old dish', 'price' => 100, 'is_available' => false],
        ['id' => 9, 'business_id' => 4, 'menu_category_id' => null, 'name' => 'Foreign', 'price' => 50, 'is_available' => true],
    ]);

    $user = new User();
    $user->id = 1;
    $this->actingAs($user, 'sanctum');
    $this->withHeader('X-Business-Id', '3');
    $this->url = '/api/v1/pos/restaurant/sold-out';
});

afterEach(fn () => Carbon::setTestNow());

it('lists the dishes that can be sold', function () {
    $this->getJson("{$this->url}/dishes")->assertOk()->assertExactJson(['data' => [
        ['id' => 1, 'name' => 'Rice', 'category' => 'Mains'], ['id' => 2, 'name' => 'Tea', 'category' => null],
    ]]);
});

it('marks a dish until someone puts it back', function () {
    $this->putJson("{$this->url}/1", ['sold_out' => true])->assertOk()->assertExactJson(['data' => [['id' => 1, 'until' => null]]]);
    Carbon::setTestNow(now()->addMonth());
    $this->getJson($this->url)->assertOk()->assertJsonPath('data.*.id', [1]);
    // Still on the menu: only marked
    expect(DB::table('restaurant_menu_items')->where('id', 1)->value('is_available'))->toBe(1);

    $this->putJson("{$this->url}/1", ['sold_out' => false])->assertOk()->assertExactJson(['data' => []]);
});

it('brings a dish back by itself at the time the till sent', function () {
    Carbon::setTestNow('2026-12-21 15:00:00');
    config(['app.timezone' => 'UTC']);
    // 5 AM in Colombo is 23:30 the evening before in UTC
    $this->putJson("{$this->url}/1", ['sold_out' => true, 'until' => '2026-12-22T05:00:00+05:30'])->assertOk();
    expect(DB::table('restaurant_menu_items')->where('id', 1)->value('sold_out_until'))->toBe('2026-12-21 23:30:00');

    Carbon::setTestNow('2026-12-21 23:29:00');
    $this->getJson($this->url)->assertJsonPath('data.*.id', [1]);
    Carbon::setTestNow('2026-12-21 23:31:00');
    $this->getJson($this->url)->assertExactJson(['data' => [], 'stock' => []]);
});

it('refuses a time that has passed and a dish of another business', function () {
    $this->putJson("{$this->url}/1", ['sold_out' => true, 'until' => now()->subHour()->toIso8601String()])->assertStatus(422)->assertJsonValidationErrors('until');
    $this->putJson("{$this->url}/1", [])->assertStatus(422)->assertJsonValidationErrors('sold_out');
    $this->putJson("{$this->url}/9", ['sold_out' => true])->assertNotFound();
    expect(DB::table('restaurant_menu_items')->whereNotNull('sold_out_at')->count())->toBe(0);
});

it('tells the Menu Items list', function () {
    $this->putJson("{$this->url}/2", ['sold_out' => true])->assertOk();
    $this->getJson('/api/v1/pos/restaurant/menu-items')->assertOk()
        ->assertJsonPath('data', fn ($rows) => collect($rows)->where('sold_out', true)->pluck('id')->all() === [2]);
});
