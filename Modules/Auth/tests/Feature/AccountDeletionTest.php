<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Payment\Exceptions\SubscriptionActionException;
use Modules\Payment\Services\SubscriptionCancellationService;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// Self-service "Delete account": the mobile app's POST /api/v1/pos/auth/account/deletion and
// the public /account-deletion page. Google Play requires both for apps with in-app sign-up.

/** Loaded once for the whole file (see AffiliateReferralTest for why). */
function accountDeletionMigration(): object
{
    static $migration = null;

    return $migration ??= require base_path('database/migrations/2026_11_29_100000_add_deletion_requested_at_to_users_table.php');
}

beforeEach(function () {
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('email')->unique();
        $t->string('password')->nullable();
        $t->string('google_id')->nullable();
        $t->boolean('is_active')->default(true);
        $t->timestamp('email_verified_at')->nullable();
        $t->timestamp('last_seen_at')->nullable();
        $t->rememberToken();
        $t->timestamps();
    });
    accountDeletionMigration()->up();
    Schema::create('settings', function (Blueprint $t) {
        $t->id();
        $t->string('scope_type');
        $t->unsignedBigInteger('scope_id');
        $t->string('key');
        $t->text('value')->nullable();
        $t->string('value_type')->default('string');
        $t->timestamps();
    });

    Schema::create('roles', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('guard_name');
        $t->timestamps();
    });
    Schema::create('permissions', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('guard_name');
        $t->timestamps();
    });
    Schema::create('model_has_roles', function (Blueprint $t) {
        $t->unsignedBigInteger('role_id');
        $t->string('model_type');
        $t->unsignedBigInteger('model_id');
    });
    Schema::create('model_has_permissions', function (Blueprint $t) {
        $t->unsignedBigInteger('permission_id');
        $t->string('model_type');
        $t->unsignedBigInteger('model_id');
    });
    Schema::create('role_has_permissions', function (Blueprint $t) {
        $t->unsignedBigInteger('permission_id');
        $t->unsignedBigInteger('role_id');
    });
    Schema::create('personal_access_tokens', function (Blueprint $t) {
        $t->id();
        $t->morphs('tokenable');
        $t->string('name');
        $t->string('token', 64)->unique();
        $t->text('abilities')->nullable();
        $t->timestamp('last_used_at')->nullable();
        $t->timestamp('expires_at')->nullable();
        $t->timestamps();
    });
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    Schema::create('hr_employees', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id')->nullable();
        $t->timestamps();
    });

    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->owner = User::create(['name' => 'Kamal', 'email' => 'kamal@example.com', 'password' => 'secret-pass-1']);
    $this->owner->assignRole('user');
    $this->owner->refresh(); // load column defaults (is_active) like a real signed-in user

    // No live Stripe subscription by default.
    $this->cancellation = Mockery::mock(SubscriptionCancellationService::class);
    $this->cancellation->shouldReceive('change')
        ->andThrow(new SubscriptionActionException('There is no active subscription to change.', 422))
        ->byDefault();
    app()->instance(SubscriptionCancellationService::class, $this->cancellation);
});

afterEach(function () {
    foreach (['hr_employees', 'businesses', 'personal_access_tokens', 'role_has_permissions', 'model_has_permissions',
        'model_has_roles', 'permissions', 'roles', 'settings', 'users'] as $table) {
        Schema::dropIfExists($table);
    }
});

function deletionApi($test, string $token, array $body)
{
    return $test->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])
        ->postJson('/api/v1/pos/auth/account/deletion', $body);
}

it('closes the account from the mobile app with the right password', function () {
    $token = $this->owner->createToken('zeebroo-mobile')->plainTextToken;
    $this->owner->createToken('desktop');

    deletionApi($this, $token, ['password' => 'secret-pass-1'])
        ->assertOk()
        ->assertJsonPath('message', 'Your account has been closed and will be permanently deleted within 30 days.');

    $user = $this->owner->fresh();
    expect($user->is_active)->toBeFalse()
        ->and($user->deletion_requested_at)->not->toBeNull()
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);
});

it('refuses a wrong password and leaves the account alone', function () {
    $token = $this->owner->createToken('zeebroo-mobile')->plainTextToken;

    deletionApi($this, $token, ['password' => 'nope'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('password');

    $user = $this->owner->fresh();
    expect($user->is_active)->toBeTrue()
        ->and($user->deletion_requested_at)->toBeNull();
});

it('does not let an admin close their own account', function () {
    $this->owner->syncRoles(['admin']);
    $token = $this->owner->createToken('zeebroo-mobile')->plainTextToken;

    deletionApi($this, $token, ['password' => 'secret-pass-1'])->assertStatus(403);

    expect($this->owner->fresh()->is_active)->toBeTrue();
});

it('stops the renewal of every business the user owns', function () {
    DB::table('businesses')->insert([
        ['user_id' => $this->owner->id, 'name' => 'Shop A', 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $this->owner->id, 'name' => 'Shop B', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $this->cancellation->shouldReceive('change')
        ->twice()
        ->withArgs(fn ($business, $user, $cancel) => $user->is($this->owner) && $cancel === true)
        ->andReturnUsing(fn () => new \Modules\Payment\Models\Payment);

    app(\Modules\Auth\Services\AccountDeletionService::class)->request($this->owner);

    expect($this->owner->fresh()->is_active)->toBeFalse();
});

it('still closes the account when Stripe is down', function () {
    DB::table('businesses')->insert(['user_id' => $this->owner->id, 'name' => 'Shop', 'created_at' => now(), 'updated_at' => now()]);
    $this->cancellation->shouldReceive('change')->once()
        ->andThrow(new SubscriptionActionException('Could not update your subscription.', 502));

    app(\Modules\Auth\Services\AccountDeletionService::class)->request($this->owner);

    expect($this->owner->fresh()->deletion_requested_at)->not->toBeNull();
});

it('shows the public deletion page to signed-out visitors', function () {
    $this->get('/account-deletion')
        ->assertOk()
        ->assertSee('Delete your')
        ->assertSee('Sign in to continue')
        ->assertDontSee('—');
});

it('closes the account on the web after the email is confirmed and signs the user out', function () {
    $this->actingAs($this->owner)->get('/account-deletion')
        ->assertOk()
        ->assertSee('Signed in as');

    $this->actingAs($this->owner)->post('/account-deletion', ['confirm_email' => 'wrong@example.com'])
        ->assertSessionHasErrors('confirm_email');
    expect($this->owner->fresh()->is_active)->toBeTrue();

    $this->actingAs($this->owner)->post('/account-deletion', ['confirm_email' => ' KAMAL@example.com '])
        ->assertRedirect('/account-deletion');

    expect($this->owner->fresh()->is_active)->toBeFalse();
    $this->assertGuest();
});
