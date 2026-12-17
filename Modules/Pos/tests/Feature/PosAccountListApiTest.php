<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\PosAccountApiController;

/*
 * GET /api/v1/pos/accounts - the invoice setup's Bank details block fills
 * itself from this list, so it must carry the account number and branch.
 */
beforeEach(function () {
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('email')->unique();
        $t->string('password')->nullable();
        $t->string('remember_token')->nullable();
        $t->timestamps();
    });
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    Schema::create('accounts', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id')->nullable();
        $t->unsignedBigInteger('business_id');
        $t->string('account_name');
        $t->string('category')->nullable();
        $t->string('bank_name')->nullable();
        $t->string('bank_account_number')->nullable();
        $t->string('branch')->nullable();
        $t->decimal('current_balance', 15, 2)->default(0);
        $t->timestamps();
    });

    DB::table('users')->insert(['id' => 1, 'name' => 'Owner', 'email' => 'owner@example.com']);
    DB::table('businesses')->insert(['id' => 3, 'user_id' => 1, 'name' => 'abc solution']);
    DB::table('businesses')->insert(['id' => 4, 'user_id' => 1, 'name' => 'other']);
    DB::table('accounts')->insert([
        ['business_id' => 3, 'account_name' => 'abc solution', 'category' => 'operating', 'bank_name' => 'Commercial Bank', 'bank_account_number' => '1234567890', 'branch' => 'Colombo 03', 'current_balance' => 100],
        ['business_id' => 4, 'account_name' => 'Not mine', 'category' => 'operating', 'bank_name' => 'HNB', 'bank_account_number' => '999', 'branch' => 'Kandy', 'current_balance' => 0],
    ]);
});

class PosAccountListTestApi extends PosAccountApiController
{
    protected function businessOrAbort(Request $request): Business
    {
        return Business::find(3);
    }
}

test('account list carries the account number and branch for the bank details block', function () {
    $request = Request::create('/api/v1/pos/accounts', 'GET');
    $request->setUserResolver(fn () => User::find(1));

    $data = app(PosAccountListTestApi::class)->index($request)->getData(true)['data'];

    expect($data)->toHaveCount(1)
        ->and($data[0]['account_name'])->toBe('abc solution')
        ->and($data[0]['bank_name'])->toBe('Commercial Bank')
        ->and($data[0]['bank_account_number'])->toBe('1234567890')
        ->and($data[0]['branch'])->toBe('Colombo 03')
        ->and($data[0]['category'])->toBe('operating');
});
