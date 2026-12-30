<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

const HTL_ROOMS = '/api/v1/pos/hotel/rooms';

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
    (require base_path('Modules/Hotel/database/migrations/2026_12_30_100000_create_hotel_rooms_table.php'))->up();

    DB::table('businesses')->insert([
        ['id' => 3, 'user_id' => 1, 'name' => 'Sea View'],
        ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top'],
    ]);
    // Billing and packages have their own tables and tests
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    htlActAs(1);
});

function htlActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

function htlRoom(array $over = []): array
{
    return $over + ['name' => '101', 'type' => 'double', 'floor' => '1', 'max_guests' => 2,
        'price_per_night' => 12500.5, 'status' => 'available', 'notes' => null];
}

it('adds, lists, edits and deletes a room', function () {
    $id = $this->postJson(HTL_ROOMS, htlRoom())->assertCreated()->assertJsonPath('data.price_per_night', 12500.5)->json('data.id');
    $this->postJson(HTL_ROOMS, htlRoom(['name' => '20']))->assertCreated();

    expect($this->getJson(HTL_ROOMS)->assertOk()->json('data.*.name'))->toBe(['20', '101']);

    $this->putJson(HTL_ROOMS."/$id", htlRoom(['status' => 'cleaning']))->assertOk()->assertJsonPath('data.status', 'cleaning');
    $this->deleteJson(HTL_ROOMS."/$id")->assertOk();
    expect(DB::table('hotel_rooms')->pluck('name')->all())->toBe(['20']);
});

it('checks the room details', function () {
    $this->postJson(HTL_ROOMS, htlRoom())->assertCreated();
    $this->postJson(HTL_ROOMS, htlRoom())->assertJsonValidationErrors('name');
    $this->postJson(HTL_ROOMS, htlRoom(['name' => '102', 'type' => 'cave', 'status' => 'gone', 'max_guests' => 0, 'price_per_night' => -1]))
        ->assertJsonValidationErrors(['type', 'status', 'max_guests', 'price_per_night']);
});

it('keeps each business to its own rooms', function () {
    DB::table('hotel_rooms')->insert(['id' => 50, 'business_id' => 4, 'name' => '101']);

    $this->postJson(HTL_ROOMS, htlRoom())->assertCreated(); // same number, other hotel
    expect($this->getJson(HTL_ROOMS)->json('data'))->toHaveCount(1);
    $this->putJson(HTL_ROOMS.'/50', htlRoom(['name' => 'x']))->assertNotFound();
    $this->deleteJson(HTL_ROOMS.'/50')->assertNotFound();
});

it('needs the rooms permission for staff', function () {
    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['pos_checkout'])]);
    htlActAs(8);
    $this->getJson(HTL_ROOMS)->assertForbidden();
    $this->postJson(HTL_ROOMS, htlRoom())->assertForbidden();

    DB::table('business_members')->update(['permissions' => json_encode(['hotel_rooms'])]);
    $this->getJson(HTL_ROOMS)->assertOk();
});
