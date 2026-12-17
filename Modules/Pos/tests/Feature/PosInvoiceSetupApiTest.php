<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\PosInvoiceSetupApiController;
use Modules\Sales\Services\InvoiceAppearanceService;

/*
 * POS Lite Invoice Setup (online/invoice-setup): printer type, Custom HTML
 * template and custom data blocks on top of the shared invoice settings.
 * Business 3 "abc solution", owner user 1.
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
    (require dirname(__DIR__, 3) . '/Settings/database/migrations/2026_04_30_181900_create_settings_table.php')->up();

    DB::table('users')->insert(['id' => 1, 'name' => 'Owner', 'email' => 'owner@example.com']);
    DB::table('businesses')->insert(['id' => 3, 'user_id' => 1, 'name' => 'abc solution']);
});

class PosInvoiceSetupTestApi extends PosInvoiceSetupApiController
{
    protected function businessOrAbort(Request $request): Business
    {
        return Business::find(3);
    }
}

function invSetupCall(string $method, array $body = []): \Illuminate\Http\JsonResponse
{
    $request = Request::create('/api/v1/pos/online/invoice-setup', $method === 'show' ? 'GET' : 'PATCH', $body);
    $request->setUserResolver(fn () => User::find(1));

    return app(PosInvoiceSetupTestApi::class)->{$method}($request);
}

function invSetupBody(array $over = []): array
{
    return array_merge([
        'template' => 'classic', 'accent_color' => '', 'paper_size' => 'a4', 'orientation' => 'portrait',
        'margin_top' => 20, 'margin_bottom' => 20, 'margin_left' => 15, 'margin_right' => 15, 'header_layout' => 'num-left',
    ], $over);
}

test('defaults include printer type, empty custom HTML and no blocks', function () {
    $d = invSetupCall('show')->getData(true)['data'];

    expect($d['template'])->toBe('classic')
        ->and($d['printer'])->toBe('laser_a4')
        ->and($d['custom_html'])->toBe('')
        ->and($d['custom_blocks'])->toBe([]);
});

test('saves printer type, custom HTML and cleaned custom data blocks', function () {
    $res = invSetupCall('update', invSetupBody([
        'template' => 'custom',
        'printer' => 'laser_a5',
        'paper_size' => 'a5',
        'custom_html' => '<html><body><h1>{{doc_title}} {{number}}</h1></body></html>',
        'custom_blocks' => [
            ['id' => 'cd1', 'title' => 'Bank Details', 'html' => '<p onclick="x()"><strong>Bank:</strong> BOC<script>alert(1)</script></p>', 'pos' => 'free', 'x' => 20, 'y' => 150, 'style' => 'box', 'width' => 55],
            ['id' => 'cd2', 'title' => '', 'html' => '   '], // empty → dropped
        ],
    ]));

    expect($res->getStatusCode())->toBe(200);
    $d = invSetupCall('show')->getData(true)['data'];

    expect($d['template'])->toBe('custom')
        ->and($d['printer'])->toBe('laser_a5')
        ->and($d['custom_html'])->toContain('{{number}}')
        ->and($d['custom_blocks'])->toHaveCount(1)
        ->and($d['custom_blocks'][0]['html'])->toBe('<p><strong>Bank:</strong> BOC</p>')
        ->and($d['custom_blocks'][0]['pos'])->toBe('free')
        ->and($d['custom_blocks'][0]['x'])->toEqual(20);
});

test('the web invoice pages keep printing a custom template with Classic', function () {
    invSetupCall('update', invSetupBody(['template' => 'custom', 'custom_html' => '<p>{{number}}</p>']));

    expect(app(InvoiceAppearanceService::class)->forBusiness(Business::find(3))['template'])->toBe('classic');
});

test('choosing Custom HTML with no HTML is refused', function () {
    $res = invSetupCall('update', invSetupBody(['template' => 'custom', 'custom_html' => '  ']));

    expect($res->getStatusCode())->toBe(422)
        ->and(invSetupCall('show')->getData(true)['data']['template'])->toBe('classic');
});

test('rejects an unknown printer type and too long custom HTML', function () {
    expect(fn () => invSetupCall('update', invSetupBody(['printer' => 'thermal_80'])))->toThrow(ValidationException::class);
    expect(fn () => invSetupCall('update', invSetupBody(['custom_html' => str_repeat('a', 60001)])))->toThrow(ValidationException::class);
});

test('saves a signature block with its image and refuses blocks too large to store', function () {
    $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    $res = invSetupCall('update', invSetupBody(['custom_blocks' => [
        ['id' => 'sg', 'kind' => 'sign', 'sig_img' => $png, 'sig_layout' => 'two', 'sig_line' => false, 'pos' => 'bottom'],
    ]]));

    expect($res->getStatusCode())->toBe(200);
    $b = invSetupCall('show')->getData(true)['data']['custom_blocks'][0];
    expect($b['kind'])->toBe('sign')
        ->and($b['sig_img'])->toBe($png)
        ->and($b['sig_layout'])->toBe('two')
        ->and($b['sig_line'])->toBeFalse()
        ->and($b['sig_date'])->toBe('auto');

    $big = 'data:image/png;base64,' . str_repeat('A', 23900);
    $res = invSetupCall('update', invSetupBody(['custom_blocks' => array_fill(0, 3, ['kind' => 'sign', 'sig_img' => $big, 'sig_img2' => $big])]));
    expect($res->getStatusCode())->toBe(422)
        // the saved block is untouched
        ->and(invSetupCall('show')->getData(true)['data']['custom_blocks'][0]['sig_img'])->toBe($png);
});

test('saving without the new fields keeps them', function () {
    invSetupCall('update', invSetupBody(['printer' => 'laser_a5', 'custom_blocks' => [['title' => 'Terms', 'html' => '<p>14 days</p>']]]));
    invSetupCall('update', invSetupBody(['template' => 'bold']));

    $d = invSetupCall('show')->getData(true)['data'];
    expect($d['template'])->toBe('bold')
        ->and($d['printer'])->toBe('laser_a5')
        ->and($d['custom_blocks'])->toHaveCount(1);
});
