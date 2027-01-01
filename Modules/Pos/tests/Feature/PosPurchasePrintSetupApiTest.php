<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\PosPurchasePrintSetupApiController;

/* Inventory → Print Setup: one saved design each for purchase orders and GRNs. */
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
    (require dirname(__DIR__, 3) . '/Settings/database/migrations/2026_04_30_181900_create_settings_table.php')->up();

    DB::table('users')->insert(['id' => 1, 'name' => 'Owner', 'email' => 'owner@example.com']);
    DB::table('businesses')->insert(['id' => 3, 'user_id' => 1, 'name' => 'abc solution']);
});

class PosPurchasePrintSetupTestApi extends PosPurchasePrintSetupApiController
{
    protected function businessOrAbort(Request $request): Business
    {
        return Business::find(3);
    }
}

function purchasePrintCall(string $method, array $body = []): \Illuminate\Http\JsonResponse
{
    $request = Request::create('/api/v1/pos/purchase-print-setup', $method === 'show' ? 'GET' : 'PUT', $body);
    $request->setUserResolver(fn () => User::find(1));

    return app(PosPurchasePrintSetupTestApi::class)->{$method}($request);
}

test('a business that never saved keeps the current design', function () {
    $d = purchasePrintCall('show')->getData(true)['data'];

    expect($d['po']['saved'])->toBeFalse()
        ->and($d['grn']['saved'])->toBeFalse()
        ->and($d['po']['template'])->toBe('current')
        ->and($d['po']['show']['prices'])->toBeTrue()
        ->and($d['grn']['show'])->toHaveKey('payments');
});

test('saving one kind leaves the other alone', function () {
    $res = purchasePrintCall('update', ['po' => [
        'template' => 'bold', 'color' => '#e11d48', 'paper' => 'a5', 'mg_top' => 0, 'lh_enabled' => false,
        'show' => ['prices' => false],
        'custom_blocks' => [
            ['id' => 's1', 'kind' => 'sign', 'sig_layout' => 'two', 'sig_label' => 'Prepared By', 'sig_label2' => 'Approved By'],
            ['id' => 't1', 'title' => 'Terms', 'html' => '<p>Ok<script>x()</script></p>'],
        ],
    ]]);
    expect($res->getStatusCode())->toBe(200);

    $d = purchasePrintCall('show')->getData(true)['data'];
    expect($d['po']['saved'])->toBeTrue()
        ->and($d['po']['template'])->toBe('bold')
        ->and($d['po']['mg_top'])->toBe(0)
        ->and($d['po']['mg_left'])->toBe(14)
        ->and($d['po']['lh_enabled'])->toBeFalse()
        ->and($d['po']['show']['prices'])->toBeFalse()
        ->and($d['po']['show']['sku'])->toBeTrue()
        ->and($d['po']['custom_blocks'])->toHaveCount(2)
        ->and($d['po']['custom_blocks'][0]['sig_label2'])->toBe('Approved By')
        ->and($d['po']['custom_blocks'][1]['html'])->not->toContain('script')
        ->and($d['grn']['saved'])->toBeFalse();
});

test('a later save can clear the colour and the blocks', function () {
    purchasePrintCall('update', ['grn' => ['color' => '#e11d48', 'custom_blocks' => [['id' => 'a', 'title' => 'Note', 'html' => '<p>Hi</p>']]]]);
    purchasePrintCall('update', ['grn' => ['color' => '', 'custom_blocks' => []]]);

    $d = purchasePrintCall('show')->getData(true)['data']['grn'];
    expect($d['color'])->toBe('')->and($d['custom_blocks'])->toBe([]);
});

test('keeps custom HTML per document and refuses one that is too long', function () {
    purchasePrintCall('update', ['po' => ['template' => 'custom', 'custom_html' => '<h1>{{number}}</h1>']]);
    purchasePrintCall('update', ['po' => ['paper' => 'a5']]);

    $d = purchasePrintCall('show')->getData(true)['data'];
    expect($d['po']['template'])->toBe('custom')
        ->and($d['po']['custom_html'])->toBe('<h1>{{number}}</h1>')
        ->and($d['grn']['custom_html'])->toBe('')
        ->and(fn () => purchasePrintCall('update', ['grn' => ['custom_html' => str_repeat('ක', 22000)]]))->toThrow(ValidationException::class);
});

test('rejects unknown templates and colours', function () {
    expect(fn () => purchasePrintCall('update', ['po' => ['template' => 'nope']]))->toThrow(ValidationException::class)
        ->and(fn () => purchasePrintCall('update', ['grn' => ['color' => 'red;x']]))->toThrow(ValidationException::class);
});
