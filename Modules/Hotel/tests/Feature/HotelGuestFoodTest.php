<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

// Food that a guest orders with the QR code in the room: from the phone to the kitchen.
const HGF_API = '/api/v1/pos/hotel';

beforeEach(function () {
    $this->travelTo('2026-12-30 08:00:00');
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->boolean('has_unlimited_access')->default(true);
        $t->dateTime('trial_ends_at')->nullable();
        $t->timestamps();
    });
    Schema::create('payments', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        foreach (['payment_type', 'payment_status', 'stripe_subscription_id'] as $c) {
            $t->string($c)->nullable();
        }
        $t->dateTime('due_at')->nullable();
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
    Schema::create('products', fn (Blueprint $t) => $t->id());
    hotelPosTables();
    Schema::drop('restaurant_orders');
    Schema::disableForeignKeyConstraints();
    foreach (['Hotel/database/migrations/2026_12_3*', 'Pos/database/migrations/2026_06_02_100000_create_pos_customers_table',
        'Pos/database/migrations/2026_12_30_115000_*', 'Pos/database/migrations/2026_11_05_100000_*', 'CRM/database/migrations/2026_11_02_100000_*',
        'CRM/database/migrations/2026_11_05_100400_*', 'Restaurant/database/migrations/2026_06_*', 'Restaurant/database/migrations/2026_12_*'] as $pattern) {
        foreach (glob(base_path("Modules/$pattern.php")) ?: glob(base_path("Modules/$pattern")) as $file) {
            $migrations[basename($file)] = $file;
        }
    }
    // Ingredient purchasing needs suppliers and more, and SQLite cannot change an enum
    $migrations = array_filter($migrations, fn (string $f) => ! preg_match('/purchase|grn|served_to/', $f), ARRAY_FILTER_USE_KEY);
    ksort($migrations);
    foreach ($migrations as $file) {
        (require $file)->up();
    }

    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hotel_room_types')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1],
    ]);
    DB::table('restaurant_tables')->insert(['id' => 5, 'business_id' => 3, 'name' => 'T5', 'status' => 'available']);
    // One Kottu costs 2 x 10 of rice = 20
    DB::table('restaurant_menu_items')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Kottu', 'price' => 50, 'is_available' => true]);
    DB::table('restaurant_menu_items')->insert([
        ['id' => 2, 'business_id' => 3, 'name' => 'Pizza', 'price' => 100, 'is_available' => true, 'combo_groups' => null, 'option_groups' => json_encode([['id' => 'size', 'name' => 'Size', 'min' => 1, 'max' => 1, 'options' => [['id' => 's', 'name' => 'Small', 'price' => 0], ['id' => 'l', 'name' => 'Large', 'price' => 30]]]])],
        ['id' => 3, 'business_id' => 3, 'name' => 'Lunch Set', 'price' => 80, 'is_available' => true, 'option_groups' => null, 'combo_groups' => json_encode([['id' => 'main', 'name' => 'Main', 'choices' => [['menu_item_id' => 1, 'price' => 0], ['menu_item_id' => 4, 'price' => 10]]]])],
        ['id' => 4, 'business_id' => 3, 'name' => 'Rice', 'price' => 40, 'is_available' => true, 'option_groups' => null, 'combo_groups' => null],
        ['id' => 5, 'business_id' => 3, 'name' => 'Hidden', 'price' => 40, 'is_available' => false, 'option_groups' => null, 'combo_groups' => null],
        ['id' => 9, 'business_id' => 4, 'name' => 'Other place', 'price' => 1, 'is_available' => true, 'option_groups' => null, 'combo_groups' => null],
    ]);
    DB::table('restaurant_ingredients')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Rice', 'unit' => 'kg', 'quantity' => 50, 'low_stock_threshold' => 1, 'cost_per_unit' => 10]);
    DB::table('restaurant_recipe_ingredients')->insert(['menu_item_id' => 1, 'ingredient_id' => 1, 'quantity_required' => 2]);

    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hgfActAs(1);
});

function hgfActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** The page is on with food, and a guest is in room 101. Returns [address of the page, stay, booking id]. */
function hgfGuest(array $over = []): array
{
    test()->putJson(HGF_API.'/guest-page', $over + ['enabled' => true, 'requests' => true, 'problems' => true, 'food' => true, 'item_ids' => []])->assertOk();
    $id = test()->postJson(HGF_API.'/bookings', ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200,
        'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 1]], 'guest' => ['name' => 'Nimal']])->assertCreated()->json('data.id');
    test()->postJson(HGF_API."/bookings/$id/check-in", ['rooms' => [1]])->assertOk();
    $stay = DB::table('hotel_stays')->where('booking_id', $id)->first();
    test()->withCredentials()->withCookie('hotel_stay', "{$stay->id}.{$stay->guest_code}");

    return [parse_url(test()->postJson(HGF_API.'/guest-page/codes', ['rooms' => [1]])->json('data.0.url'), PHP_URL_PATH), $stay, $id];
}

function hgfNames(string $url): array
{
    return collect(test()->getJson("$url/menu")->assertOk()->json('data.groups'))->flatMap(fn ($g) => array_column($g['items'], 'name'))->sort()->values()->all();
}

function hgfWaiting(): array
{
    return test()->getJson(HGF_API.'/food-orders')->assertOk()->json('data.waiting');
}

it('is off until the hotel turns it on, and an older app does not change it', function () {
    [$url] = hgfGuest(['food' => false]);
    $this->getJson("$url/state")->assertJsonPath('data.can.food', false);
    $this->getJson("$url/menu")->assertJsonValidationErrors('items');
    $this->postJson("$url/food", ['items' => [['id' => 1, 'quantity' => 1]]])->assertJsonValidationErrors('items');
    $old = ['enabled' => true, 'requests' => true, 'problems' => true, 'item_ids' => []];
    $this->putJson(HGF_API.'/guest-page', $old + ['food' => true])->assertOk()->assertJsonPath('data.has_restaurant', true);
    $this->putJson(HGF_API.'/guest-page', $old)->assertOk()->assertJsonPath('data.settings.food', true);
    $this->getJson("$url/state")->assertJsonPath('data.can.food', true);
});

it('shows the menu only after the code, without hidden or sold out dishes', function () {
    [$url] = hgfGuest();
    expect(hgfNames($url))->toBe(['Kottu', 'Lunch Set', 'Pizza', 'Rice']);
    DB::table('restaurant_menu_items')->where('id', 1)->update(['sold_out_at' => now()]);
    $data = $this->getJson("$url/menu")->json('data');
    expect(hgfNames($url))->toBe(['Lunch Set', 'Pizza', 'Rice'])
        ->and(array_column(collect($data['groups'])->flatMap(fn ($g) => $g['items'])->firstWhere('id', 3)['combo'][0]['choices'], 'name'))->toBe(['Rice']);
    DB::table('restaurant_menu_items')->where('id', 4)->update(['sold_out_at' => now()]);
    expect(hgfNames($url))->toBe(['Pizza']); // nothing left to choose in the set
    $this->withCookie('hotel_stay', '1.xxxx')->getJson("$url/menu")->assertForbidden();
});

it('follows the hours and prices of the room service menus', function () {
    [$url] = hgfGuest(['timezone' => 'Asia/Colombo']); // 08:00 UTC is 13:30 there
    $menu = fn (int $id, array $o) => DB::table('restaurant_menus')->insert($o + ['id' => $id, 'business_id' => 3, 'is_active' => true, 'sort_order' => $id]);
    $menu(1, ['name' => 'Breakfast', 'order_types' => '["room_service"]', 'start_time' => '07:00', 'end_time' => '11:00']);
    $menu(2, ['name' => 'Tables', 'order_types' => '["dine_in"]', 'start_time' => null, 'end_time' => null]);
    DB::table('restaurant_menu_entries')->insert([['menu_id' => 1, 'menu_item_id' => 1, 'price' => null, 'sort_order' => 0], ['menu_id' => 2, 'menu_item_id' => 2, 'price' => null, 'sort_order' => 0]]);
    $this->getJson("$url/menu")->assertJsonPath('data.groups', [])->assertJsonPath('data.next.0', 'Breakfast: Every day, 7:00 AM - 11:00 AM');
    $menu(3, ['name' => 'Lunch', 'order_types' => '["room_service"]', 'start_time' => '13:00', 'end_time' => '14:00']);
    DB::table('restaurant_menu_entries')->insert(['menu_id' => 3, 'menu_item_id' => 1, 'price' => 65, 'sort_order' => 0]);
    expect(hgfNames($url))->toBe(['Kottu']);
    $this->postJson("$url/food", ['items' => [['id' => 1, 'quantity' => 2]]])->assertOk()->assertJsonPath('data.requests.0.price', '130.00');
    $this->postJson(HGF_API.'/food-orders/'.hgfWaiting()[0]['id'].'/accept')->assertOk();
    expect((float) DB::table('restaurant_order_items')->value('unit_price'))->toBe(65.0);
});

it('waits for the staff, then goes to the kitchen as room service and follows it', function () {
    [$url, $stay, $booking] = hgfGuest();
    $this->postJson("$url/food", ['items' => [
        ['id' => 1, 'quantity' => 2], ['id' => 2, 'quantity' => 1, 'option_ids' => ['l']], ['id' => 3, 'quantity' => 1, 'combo_picks' => [['group_id' => 'main', 'menu_item_id' => 4]]],
    ], 'note' => 'No nuts'])->assertOk()->assertJsonPath('data.requests.0.status', 'sent')->assertJsonPath('data.requests.0.food', ['2 x Kottu', '1 x Pizza (Large)', '1 x Lunch Set (Rice)'])
        ->assertJsonPath('data.requests.0.price', '320.00');
    expect(DB::table('restaurant_orders')->count())->toBe(0);
    $this->getJson(HGF_API.'/alerts/guest')->assertJsonPath('data.food', 1)->assertJsonPath('data.news.0.kind', 'food')->assertJsonCount(1, 'data.news');

    [$order] = hgfWaiting();
    expect($order)->toMatchArray(['room_name' => '101', 'guest' => 'Nimal', 'note' => 'No nuts', 'total' => 320, 'sold_out' => []]);
    $this->postJson(HGF_API."/requests/{$order['id']}/finish")->assertJsonValidationErrors('request'); // never done without the kitchen
    $ticket = $this->postJson(HGF_API."/food-orders/{$order['id']}/accept")->assertOk()->assertJsonPath('data.waiting', [])->json('data.ticket');
    expect($ticket)->toMatchArray(['order_type' => 'room_service', 'room_name' => '101', 'notes' => 'No nuts'])->and($ticket['items'])->toHaveCount(3)
        ->and($ticket['items'][2]['combo_items'][0]['name'])->toBe('Rice');
    $this->postJson(HGF_API."/food-orders/{$order['id']}/accept")->assertJsonValidationErrors('request'); // clicked on two PCs

    $row = DB::table('restaurant_orders')->sole();
    expect($row)->order_type->toBe('room_service')->status->toBe('pending')->hotel_stay_id->toEqual($stay->id)->and((float) $row->subtotal)->toBe(320.0);
    foreach (['pending' => 'accepted', 'preparing' => 'preparing', 'ready' => 'ready', 'served' => 'done', 'cancelled' => 'declined'] as $kitchen => $guest) {
        DB::table('restaurant_orders')->update(['status' => $kitchen]);
        $this->getJson("$url/state")->assertJsonPath('data.requests.0.status', $guest);
    }
    DB::table('restaurant_orders')->update(['status' => 'served']); // still not paid
    $this->postJson(HGF_API."/bookings/$booking/check-out", ['total' => 200, 'paid_total' => 0, 'paid_amount' => 200, 'paid_method' => 'cash'])->assertJsonValidationErrors('status');
});

it('takes the price from the menu and refuses what cannot be ordered', function () {
    [$url] = hgfGuest();
    foreach ([['id' => 2], ['id' => 2, 'option_ids' => ['x']], ['id' => 3], ['id' => 3, 'combo_picks' => [['group_id' => 'main', 'menu_item_id' => 2]]], ['id' => 5], ['id' => 9], ['id' => 1, 'quantity' => 21]] as $line) {
        $this->postJson("$url/food", ['items' => [$line + ['quantity' => 1]]])->assertUnprocessable();
    }
    $this->postJson("$url/food", ['items' => []])->assertUnprocessable();
    $this->postJson("$url/food", ['items' => [['id' => 1, 'quantity' => 1, 'price' => 1, 'unit_price' => 1]]])->assertOk()->assertJsonPath('data.requests.0.price', '50.00');
    expect(DB::table('hotel_guest_requests')->count())->toBe(1);
});

it('saves the same order once, and lets a guest have three open orders', function () {
    [$url] = hgfGuest();
    $send = fn (int $n) => $this->postJson("$url/food", ['items' => [['id' => 1, 'quantity' => $n]]]);
    $send(1)->assertOk();
    $send(1)->assertOk();
    expect(hgfWaiting())->toHaveCount(1);
    $send(2)->assertOk();
    $send(3)->assertOk();
    $send(4)->assertJsonValidationErrors('items');
});

it('does not sell more of a ready made dish than there is', function () {
    [$url] = hgfGuest();
    DB::table('restaurant_menu_items')->where('id', 4)->update(['is_outsourced' => true, 'outsource_track_stock' => true, 'outsource_oversell' => false, 'outsource_stock' => 2]);
    $this->postJson("$url/food", ['items' => [['id' => 4, 'quantity' => 3]]])->assertJsonValidationErrors('items');
    $this->postJson("$url/food", ['items' => [['id' => 4, 'quantity' => 2]]])->assertOk();
    DB::table('restaurant_menu_items')->where('id', 4)->update(['outsource_stock' => 0]);
    [$order] = hgfWaiting();
    expect($order['sold_out'])->toBe(['Rice']);
    $this->postJson(HGF_API."/food-orders/{$order['id']}/accept")->assertUnprocessable();
    expect(hgfWaiting())->toHaveCount(1)->and(DB::table('restaurant_orders')->count())->toBe(0); // nothing half saved
});

it('can be declined, and only by the front desk or the till of this hotel', function () {
    [$url] = hgfGuest();
    $this->postJson("$url/food", ['items' => [['id' => 1, 'quantity' => 1]]])->assertOk();
    $id = hgfWaiting()[0]['id'];
    DB::table('business_members')->insert([
        ['user_id' => 7, 'business_id' => 3, 'role' => 'staff', 'permissions' => json_encode(['hotel_housekeeping']), 'status' => 'active'],
        ['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'permissions' => json_encode(['rst_pos']), 'status' => 'active'],
    ]);
    hgfActAs(7);
    $this->getJson(HGF_API.'/food-orders')->assertForbidden();
    $this->postJson(HGF_API."/food-orders/$id/accept")->assertForbidden();
    $this->getJson(HGF_API.'/alerts/guest')->assertOk()->assertJsonPath('data.food', 0)->assertJsonPath('data.news', []);
    hgfActAs(8);
    $this->getJson(HGF_API.'/alerts/guest')->assertJsonPath('data.food', 1);
    $this->postJson(HGF_API."/food-orders/$id/decline")->assertOk()->assertJsonPath('data.waiting', []);
    $this->postJson(HGF_API."/food-orders/$id/accept")->assertJsonValidationErrors('request');
    $this->getJson("$url/state")->assertJsonPath('data.requests.0.status', 'declined')->assertJsonPath('data.requests.0.price', null);
    hgfActAs(2);
    $this->withHeader('X-Business-Id', '4')->postJson(HGF_API."/food-orders/$id/accept")->assertNotFound();
});

it('shows in guest requests, and an older app can accept it there', function () {
    [$url] = hgfGuest();
    $this->postJson("$url/food", ['items' => [['id' => 1, 'quantity' => 1]]])->assertOk();
    $row = $this->getJson(HGF_API.'/requests')->assertOk()->json('data.waiting.0');
    expect($row['food'][0])->toMatchArray(['quantity' => 1, 'name' => 'Kottu'])->and($row['is_new'])->toBeTrue();
    $this->postJson(HGF_API."/requests/{$row['id']}/accept")->assertOk()->assertJsonPath('data.waiting', []);
    expect(DB::table('restaurant_orders')->count())->toBe(1);
});
