<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Restaurant\Models\Reservation;

// Desktop reservations: list filters, ownership checks and the double-booking warning.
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
    Schema::create('pos_sales', fn (Blueprint $t) => $t->id());
    (require base_path('Modules/Restaurant/database/migrations/2026_06_18_400300_create_restaurant_tables_table.php'))->up();
    (require base_path('Modules/Restaurant/database/migrations/2026_06_18_400600_create_restaurant_reservations_table.php'))->up();
    (require base_path('Modules/Restaurant/database/migrations/2026_06_18_400400_create_restaurant_orders_table.php'))->up();
    (require base_path('Modules/Restaurant/database/migrations/2026_12_24_170000_add_waiter_name_and_no_show_bookings.php'))->up();

    DB::table('businesses')->insert([
        ['id' => 3, 'user_id' => 1, 'name' => 'Cafe'],
        ['id' => 4, 'user_id' => 2, 'name' => 'Other'],
    ]);
    DB::table('restaurant_tables')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'T1', 'capacity' => 4, 'status' => 'available'],
        ['id' => 9, 'business_id' => 4, 'name' => 'X9', 'capacity' => 4, 'status' => 'available'],
    ]);

    $user = new User();
    $user->id = 1;
    $this->actingAs($user, 'sanctum');
    $this->withHeader('X-Business-Id', '3');
});

function rsvBody(array $over = []): array
{
    return $over + ['customer_name' => 'Nimal', 'party_size' => 2, 'table_id' => 1, 'reserved_at' => '2026-12-21T19:00', 'duration_minutes' => 90];
}

function rsvUrl(string $path = ''): string
{
    return '/api/v1/pos/restaurant/reservations' . $path;
}

it('has every route the desktop app calls', function () {
    foreach (['index', 'board', 'store', 'update', 'status', 'destroy'] as $name) {
        expect(Route::has("api.api.restaurant.reservations.$name"))->toBeTrue();
    }
});

it('saves a booking and returns the time exactly as entered', function () {
    $this->postJson(rsvUrl(), rsvBody())->assertCreated()
        ->assertJsonPath('data.reserved_at', '2026-12-21T19:00')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.table.name', 'T1');
});

it('rejects a table of another business', function () {
    $this->postJson(rsvUrl(), rsvBody(['table_id' => 9]))->assertStatus(422)->assertJsonValidationErrors('table_id');
});

it('warns about a double booking and saves it when staff confirm', function () {
    $this->postJson(rsvUrl(), rsvBody())->assertCreated();

    $this->postJson(rsvUrl(), rsvBody(['reserved_at' => '2026-12-21T20:00']))->assertStatus(409)
        ->assertJsonPath('code', 'table_booked')
        ->assertJsonPath('conflicts.0.customer_name', 'Nimal');
    expect(Reservation::count())->toBe(1);

    $this->postJson(rsvUrl(), rsvBody(['reserved_at' => '2026-12-21T20:00', 'allow_overlap' => true]))->assertCreated();
});

it('does not warn for back-to-back, cancelled or table-less bookings', function () {
    $this->postJson(rsvUrl(), rsvBody())->assertCreated();
    $this->postJson(rsvUrl(), rsvBody(['reserved_at' => '2026-12-21T20:30']))->assertCreated();
    $this->postJson(rsvUrl(), rsvBody(['reserved_at' => '2026-12-21T17:30']))->assertCreated();
    $this->postJson(rsvUrl(), rsvBody(['table_id' => null]))->assertCreated();

    Reservation::query()->update(['status' => 'cancelled']);
    $this->postJson(rsvUrl(), rsvBody())->assertCreated();
});

it('filters by search, status and the date on the PC', function () {
    foreach ([['Old', '2026-12-20 19:00', 'completed'], ['Now', '2026-12-21 19:00', 'pending'], ['Later', '2026-12-25 19:00', 'confirmed']] as [$name, $at, $status]) {
        Reservation::create(['business_id' => 3, 'table_id' => 1, 'customer_name' => $name, 'party_size' => 2, 'reserved_at' => $at, 'status' => $status]);
    }
    Reservation::create(['business_id' => 4, 'customer_name' => 'Foreign', 'party_size' => 2, 'reserved_at' => '2026-12-21 19:00']);

    $names = fn (string $q) => array_column($this->getJson(rsvUrl("?today=2026-12-21&$q"))->assertOk()->json('data'), 'customer_name');

    expect($names('range=today'))->toBe(['Now'])
        ->and($names('range=upcoming'))->toBe(['Now', 'Later'])
        ->and($names('range=all'))->toBe(['Later', 'Now', 'Old'])
        ->and($names('range=all&q=lat'))->toBe(['Later'])
        ->and($names('range=all&q=T1&status=completed'))->toBe(['Old']);

    // The counts cover the date range, not only the chosen status
    expect($this->getJson(rsvUrl('?today=2026-12-21&range=upcoming&status=pending'))->json('status_counts'))
        ->toEqualCanonicalizing(['confirmed' => 1, 'pending' => 1]);
});

it('edits, moves on and deletes only its own bookings', function () {
    $own     = Reservation::create(['business_id' => 3, 'table_id' => 1, 'customer_name' => 'A', 'party_size' => 2, 'reserved_at' => '2026-12-21 19:00']);
    $foreign = Reservation::create(['business_id' => 4, 'customer_name' => 'B', 'party_size' => 2, 'reserved_at' => '2026-12-21 19:00']);

    // Editing a booking never clashes with itself
    $this->putJson(rsvUrl("/{$own->id}"), rsvBody(['status' => 'confirmed', 'party_size' => 5]))->assertOk()->assertJsonPath('data.party_size', 5);
    $this->patchJson(rsvUrl("/{$own->id}/status"), ['status' => 'seated'])->assertOk()->assertJsonPath('data.status', 'seated');
    $this->patchJson(rsvUrl("/{$own->id}/status"), ['status' => 'nope'])->assertStatus(422);

    $this->putJson(rsvUrl("/{$foreign->id}"), rsvBody(['status' => 'confirmed']))->assertNotFound();
    $this->patchJson(rsvUrl("/{$foreign->id}/status"), ['status' => 'seated'])->assertNotFound();
    $this->deleteJson(rsvUrl("/{$foreign->id}"))->assertNotFound();

    $this->deleteJson(rsvUrl("/{$own->id}"))->assertOk();
    expect(Reservation::pluck('id')->all())->toBe([$foreign->id]);
});

function rsvTable(int $id = 1): string
{
    return DB::table('restaurant_tables')->where('id', $id)->value('status');
}

function rsvAt(string $status, string $at, ?int $table = 1): Reservation
{
    return Reservation::create(['business_id' => 3, 'table_id' => $table, 'customer_name' => $status, 'party_size' => 2, 'reserved_at' => $at, 'status' => $status]);
}

it('gives the table screens the bookings still waiting, on the date of the PC', function () {
    rsvAt('pending', '2026-12-21 19:00');
    rsvAt('confirmed', '2026-12-20 23:30'); // past midnight it still holds the table
    rsvAt('confirmed', '2026-12-20 10:00');
    rsvAt('seated', '2026-12-21 18:00');
    rsvAt('no_show', '2026-12-21 12:00');
    rsvAt('pending', '2026-12-21 20:00', null);
    rsvAt('pending', '2026-12-24 20:00');
    Reservation::create(['business_id' => 4, 'table_id' => 9, 'customer_name' => 'Foreign', 'party_size' => 2, 'reserved_at' => '2026-12-21 19:00']);

    $data = $this->getJson(rsvUrl('/board?today=2026-12-21'))->assertOk()->json('data');
    expect(array_column($data['bookings'], 'reserved_at'))->toBe(['2026-12-20T23:30', '2026-12-21T19:00'])
        ->and($data['tables'])->toBe([['id' => 1, 'status' => 'available']]);
    $this->getJson(rsvUrl('/board'))->assertStatus(422);
});

it('occupies the table while guests are seated and frees it after', function () {
    DB::table('restaurant_tables')->insert(['id' => 2, 'business_id' => 3, 'name' => 'T2', 'capacity' => 4, 'status' => 'available']);
    $r    = rsvAt('confirmed', now()->toDateTimeString());
    $body = rsvBody(['status' => 'seated', 'reserved_at' => now()->toDateTimeString()]);

    $this->patchJson(rsvUrl("/{$r->id}/status"), ['status' => 'seated'])->assertOk();
    expect(rsvTable())->toBe('occupied');

    $this->putJson(rsvUrl("/{$r->id}"), ['table_id' => 2] + $body)->assertOk(); // moved to another table
    expect([rsvTable(), rsvTable(2)])->toBe(['available', 'occupied']);

    $this->patchJson(rsvUrl("/{$r->id}/status"), ['status' => 'completed'])->assertOk();
    expect(rsvTable(2))->toBe('available');

    $this->patchJson(rsvUrl("/{$r->id}/status"), ['status' => 'seated'])->assertOk();
    $this->deleteJson(rsvUrl("/{$r->id}"))->assertOk();
    expect(rsvTable(2))->toBe('available');
});

it('keeps a table with an unpaid order occupied, and asks before seating guests on it', function () {
    DB::table('restaurant_orders')->insert(['business_id' => 3, 'table_id' => 1, 'order_number' => 'O1', 'order_type' => 'dine_in', 'status' => 'served']);
    DB::table('restaurant_tables')->where('id', 1)->update(['status' => 'occupied']);
    $r = rsvAt('confirmed', now()->toDateTimeString());

    $this->patchJson(rsvUrl("/{$r->id}/status"), ['status' => 'seated', 'check_table' => true])->assertStatus(409)->assertJsonPath('code', 'table_busy');
    expect($r->fresh()->status)->toBe('confirmed');

    $this->patchJson(rsvUrl("/{$r->id}/status"), ['status' => 'seated'])->assertOk();
    $this->patchJson(rsvUrl("/{$r->id}/status"), ['status' => 'completed'])->assertOk();
    expect(rsvTable())->toBe('occupied');
});

it('marks a no-show and turns it back into a cancelled booking on rollback', function () {
    $r = rsvAt('confirmed', '2026-12-21 19:00');
    $this->patchJson(rsvUrl("/{$r->id}/status"), ['status' => 'no_show'])->assertOk()->assertJsonPath('data.status_label', 'No-show');
    expect(rsvTable())->toBe('available');
    $this->postJson(rsvUrl(), rsvBody())->assertCreated(); // no longer in the way

    (require base_path('Modules/Restaurant/database/migrations/2026_12_24_170000_add_waiter_name_and_no_show_bookings.php'))->down();
    expect($r->fresh()->status)->toBe('cancelled')->and(Schema::hasColumn('restaurant_orders', 'waiter_name'))->toBeFalse();
});
