<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\CustomTemplateService;

// Custom website templates: starter download, upload checks, sandboxed serving, Shop API routes.
beforeEach(function () {
    Storage::fake('local');
    Schema::create('ecom_stores', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('slug')->unique();
        $t->string('template', 30)->default('classic');
        $t->boolean('is_published')->default(false);
        $t->json('custom_template')->nullable();
        $t->boolean('custom_template_active')->default(false);
        $t->string('whatsapp_number')->nullable();
        $t->json('layout')->nullable();
        $t->json('chatbot')->nullable();
        $t->timestamps();
    });
    $this->store = Store::create(['business_id' => 1, 'name' => 'ABC', 'slug' => 'abc', 'is_published' => true]);
    $this->svc   = app(CustomTemplateService::class);
});

/** A .zip with the given files (path => contents) as an upload. */
function templateZip(array $files, string $name = 'template.zip'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'tpl');
    $zip  = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $p => $body) {
        $zip->addFromString($p, $body);
    }
    $zip->close();

    return new UploadedFile($path, $name, 'application/zip', null, true);
}

function goodTemplate(array $extra = []): array
{
    return array_merge([
        'manifest.json'     => json_encode(['name' => 'My shop', 'version' => '1.2.0']),
        'index.html'        => '<!doctype html><html><head><link rel="stylesheet" href="assets/s.css"><script src="zeebroo.js"></script></head><body><a href="#/cart">Cart</a><img src="img/a.png"><script>Zeebroo.catalog(); Zeebroo.checkout({});</script></body></html>',
        'zeebroo.js'        => 'window.Zeebroo={}',
        'assets/s.css'      => 'body{background:url(../img/a.png)}',
        'img/a.png'         => 'png',
    ], $extra);
}

function checkOf(array $result, string $key): array
{
    return collect($result['checks'])->firstWhere('key', $key);
}

it('the starter template passes its own checks', function () {
    $path = $this->svc->starterZip($this->store);
    $result = $this->svc->install($this->store, new UploadedFile($path, 'starter.zip', 'application/zip', null, true));

    expect($result['ok'])->toBeTrue()
        ->and(checkOf($result, 'features')['status'])->toBe('ok')
        ->and($result['template']['name'])->toBe('Starter shop');

    // The download is set up for this shop.
    $zip = new ZipArchive();
    $zip->open($path);
    expect($zip->getFromName('zeebroo.config.js'))->toContain('"abc"')->toContain('/api/v1/shop');
    $zip->close();
    @unlink($path);
});

it('installs a good template and keeps the website on the built-in design until switched on', function () {
    $result = $this->svc->install($this->store, templateZip(goodTemplate()));

    expect($result['ok'])->toBeTrue();
    $this->store->refresh();
    expect($this->store->custom_template['name'])->toBe('My shop')
        ->and($this->store->usesCustomTemplate())->toBeFalse();
    Storage::disk('local')->assertExists($this->store->custom_template['dir'] . '/site/index.html');
    Storage::disk('local')->assertExists($this->store->custom_template['dir'] . '/package.zip');
});

it('accepts a zipped folder', function () {
    $files = collect(goodTemplate())->mapWithKeys(fn ($v, $k) => ['my-shop/' . $k => $v])->all();

    expect($this->svc->install($this->store, templateZip($files))['ok'])->toBeTrue();
});

it('refuses server code, unsafe paths, missing files and root links', function (array $extra, string $failing) {
    $result = $this->svc->install($this->store, templateZip(goodTemplate($extra)));

    expect($result['ok'])->toBeFalse()
        ->and(checkOf($result, $failing)['status'])->toBe('fail')
        ->and($this->store->refresh()->custom_template)->toBeNull();
})->with([
    'php file'        => [['api.php' => '<?php echo 1;'], 'types'],
    'path traversal'  => [['../evil.html' => 'x'], 'paths'],
    'no sdk'          => [['about.html' => '<html><head></head><body>About</body></html>'], 'sdk'],
    'missing image'   => [['index.html' => '<html><head><script src="zeebroo.js"></script></head><body><img src="img/missing.png"></body></html>'], 'links'],
    'root link'       => [['index.html' => '<html><head><script src="zeebroo.js"></script><link href="/assets/s.css" rel="stylesheet"></head></html>'], 'links'],
    'bad manifest'    => [['manifest.json' => '{"version":"1"}'], 'manifest'],
]);

it('serves the template sandboxed, with the Shop API config, when switched on', function () {
    $this->svc->install($this->store, templateZip(goodTemplate()));
    $this->svc->setActive($this->store->refresh(), true);

    $res = $this->get('/shop/abc');
    $res->assertOk()
        ->assertHeader('Content-Security-Policy', CustomTemplateService::SANDBOX)
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $html = $res->getContent();
    expect($html)->toContain('window.ZEEBROO_CONFIG=')
        ->toContain('"shop":"abc"')
        ->toContain('href="/shop/abc/site/assets/s.css"')
        ->toContain('src="/shop/abc/site/zeebroo.js"')
        ->toContain('href="#/cart"'); // hash links stay as they are

    $this->get('/shop/abc/site/assets/s.css')->assertOk()
        ->assertHeader('Content-Type', 'text/css; charset=utf-8')
        ->assertHeader('Content-Security-Policy', CustomTemplateService::SANDBOX);
    $this->get('/shop/abc/site/nope.css')->assertNotFound();
    $this->get('/shop/abc/site/..%2F..%2F.env')->assertNotFound();
});

it('keeps a visitor\'s window.name (the cart) across template pages', function () {
    $this->svc->install($this->store, templateZip(goodTemplate()));
    $this->svc->setActive($this->store->refresh(), true);

    // First page: a new visitor cookie, nothing saved yet.
    $res = $this->get('/shop/abc');
    $res->assertCookie(CustomTemplateService::VISITOR_COOKIE);
    $token = $res->getCookie(CustomTemplateService::VISITOR_COOKIE)->getValue();
    expect($this->svc->validVisitorToken($this->store, $token))->toBeTrue()
        ->and($res->getContent())->toContain('/api/v1/shop/abc/visitor-storage')->toContain(',v=null,');

    // The page saves window.name (text/plain body, as fetch keepalive sends it).
    $cart = json_encode(['__zb' => ['zb-cart-abc' => ['110:7' => 1]]]);
    $save = fn (array $body) => $this->call('POST', '/api/v1/shop/abc/visitor-storage', [], [], [], ['CONTENT_TYPE' => 'text/plain'], json_encode($body));
    $save(['token' => $token, 'value' => $cart, 'seq' => 200])->assertNoContent();
    $save(['token' => $token, 'value' => '{}', 'seq' => 100])->assertNoContent(); // older, dropped
    $save(['token' => 'x' . substr($token, 1), 'value' => '{}', 'seq' => 300])->assertStatus(422);

    // Another page with the same cookie gets it back.
    $html = $this->withCookie(CustomTemplateService::VISITOR_COOKIE, $token)->get('/shop/abc/site/index.html')->getContent();
    expect($html)->toContain('110:7');
});

it('replaces the old template files on a new upload and removes them on delete', function () {
    $this->svc->install($this->store, templateZip(goodTemplate()));
    $old = $this->store->refresh()->custom_template['dir'];
    $this->svc->install($this->store, templateZip(goodTemplate(['manifest.json' => json_encode(['name' => 'My shop', 'version' => '2.0.0'])])));
    $new = $this->store->refresh()->custom_template['dir'];

    expect($new)->not->toBe($old)->and($this->store->custom_template['version'])->toBe('2.0.0');
    Storage::disk('local')->assertMissing($old . '/site/index.html');

    $this->svc->remove($this->store);
    Storage::disk('local')->assertMissing($new . '/site/index.html');
    expect($this->store->refresh()->custom_template)->toBeNull();
});

it('previews a template that is not switched on, without sending orders', function () {
    $this->svc->install($this->store, templateZip(goodTemplate()));
    expect($this->store->refresh()->usesCustomTemplate())->toBeFalse();

    $res = $this->get('/shop/abc/preview');
    $res->assertOk()
        ->assertHeader('Content-Security-Policy', CustomTemplateService::SANDBOX)
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertCookieMissing(CustomTemplateService::VISITOR_COOKIE);
    expect($res->getContent())->toContain('"preview":true')
        ->toContain('href="/shop/abc/preview/assets/s.css"')
        ->toContain('orders and messages are not sent')
        ->not->toContain('visitor-storage');

    $this->get('/shop/abc/preview/assets/s.css')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
});

it('adds the WhatsApp button and chat box to template pages once switched on and set up', function () {
    $this->svc->install($this->store, templateZip(goodTemplate()));
    $store = $this->store->refresh();

    // Nothing is added until the owner switches an extra on.
    expect($this->svc->file($store, 'index.html')[0])->not->toContain('extras.js');
    expect($this->svc->extraBlocker($store, 'whatsapp'))->not->toBeNull();

    $store->whatsapp_number = '+94 77 123 4567';
    $store->save();
    $this->svc->setExtras($store, ['whatsapp' => true, 'bogus' => true]);
    $store->refresh();
    expect($this->svc->extras($store))->toBe(['chat' => false, 'whatsapp' => true])
        ->and($this->svc->file($store, 'index.html')[0])->toContain('/shop/abc/extras.js');

    $js = $this->get('/shop/abc/extras.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8')->getContent();
    expect($js)->toContain('https://wa.me/94771234567')->not->toContain('sf-chat-btn');

    // The chat box needs a chat design picked in the Chat box part.
    expect($this->svc->extraBlocker($store, 'chat'))->toBe('Pick a chat box design in the Chat box part first.');
    $store->layout       = ['chat' => 'card'];
    $store->is_published = false; // payment methods are only listed for a published store (tables not set up here)
    $store->save();
    $this->svc->setExtras($store->refresh(), ['chat' => true]);
    $js = $this->get('/shop/abc/extras.js')->getContent();
    expect($js)->toContain('sf-chat-btn')->toContain('chat-card')->toContain('function chatBox(CHAT, PRODUCTS, CATS)')
        ->toContain('"product":"#/p/{id}"');
});

it('keeps website extras when a new version is uploaded and says which version it replaced', function () {
    $this->svc->install($this->store, templateZip(goodTemplate()));
    $this->svc->setExtras($this->store->refresh(), ['whatsapp' => true]);
    $result = $this->svc->install($this->store->refresh(), templateZip(goodTemplate([
        'manifest.json' => json_encode(['name' => 'My shop', 'version' => '2.0.0', 'links' => ['product' => 'product.html?id={id}', 'shop' => 'javascript:alert(1)']]),
    ])));

    expect($result['previous'])->toBe(['name' => 'My shop', 'version' => '1.2.0'])
        ->and($this->svc->extras($this->store->refresh())['whatsapp'])->toBeTrue()
        ->and($this->store->custom_template['links'])->toBe(['product' => 'product.html?id={id}']);
});

it('exports the custom template set up for this shop', function () {
    $this->svc->install($this->store, templateZip(goodTemplate(['zeebroo.config.js' => 'window.ZEEBROO_CONFIG={shop:"other"}'])));
    $zip = new ZipArchive();
    $zip->open($path = $this->svc->exportZip($this->store->refresh(), 'custom'));

    expect($zip->getFromName('zeebroo.config.js'))->toContain('"abc"')
        ->and($zip->getFromName('index.html'))->toContain('window.ZEEBROO_CONFIG=')->toContain('href="assets/s.css"')
        ->and($zip->getFromName('README.txt'))->toContain('/api/v1/shop/abc');
    $zip->close();
    @unlink($path);
});

it('answers Shop API order tracking cross-origin', function () {
    $this->getJson('/api/v1/shop/nope')->assertNotFound();
    $this->withHeaders(['Origin' => 'https://other-site.example'])
        ->postJson('/api/v1/shop/abc/track', [])
        ->assertUnprocessable()
        ->assertHeader('Access-Control-Allow-Origin', '*');
});
