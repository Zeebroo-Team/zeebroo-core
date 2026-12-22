<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Developers\Models\Webhook;
use Modules\Developers\Models\WebhookDelivery;
use Modules\Developers\Services\WebhookDispatcher;
use Modules\Developers\Support\BusinessEvent;
use Modules\Developers\Support\WebhookEvents;

// Developers > Webhooks: events are grouped per feature, only fire for features
// that are on, and are POSTed signed to every webhook that listens for them.
beforeEach(function () {
    Schema::create('developer_webhooks', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('url');
        $t->string('secret', 64)->nullable();
        $t->json('events');
        $t->boolean('is_active')->default(true);
        $t->unsignedInteger('failure_count')->default(0);
        $t->timestamp('last_triggered_at')->nullable();
        $t->timestamps();
    });
    (require base_path('Modules/Developers/database/migrations/2026_12_22_150000_add_failure_fields_to_developer_webhooks_table.php'))->up();
    (require base_path('Modules/Developers/database/migrations/2026_12_22_170000_add_custom_headers_to_developer_webhooks_table.php'))->up();
    foreach ([
        '2026_09_03_100000_create_pos_notifications_table.php',
        '2026_09_03_110000_add_dismissed_at_to_pos_notifications_table.php',
        '2026_10_07_100000_add_user_id_to_pos_notifications_table.php',
        '2026_11_07_100000_add_action_url_to_pos_notifications_table.php',
    ] as $file) {
        (require base_path('Modules/Pos/database/migrations/'.$file))->up();
    }
    Schema::create('developer_webhook_deliveries', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('webhook_id');
        $t->unsignedBigInteger('business_id');
        $t->uuid('delivery_uuid');
        $t->string('event', 80);
        $t->string('status', 12)->default('pending');
        $t->boolean('is_test')->default(false);
        $t->unsignedBigInteger('redelivery_of')->nullable();
        $t->unsignedSmallInteger('http_status')->nullable();
        $t->unsignedTinyInteger('attempts')->default(0);
        $t->unsignedInteger('duration_ms')->nullable();
        $t->json('payload');
        $t->json('request_headers')->nullable();
        $t->text('response_body')->nullable();
        $t->string('error', 500)->nullable();
        $t->timestamp('delivered_at')->nullable();
        $t->timestamps();
    });
    Schema::create('automation_flows', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name')->nullable();
        $t->boolean('is_active')->default(false);
        $t->string('trigger_type')->nullable();
        $t->json('trigger_config')->nullable();
        $t->json('flow_data')->nullable();
        $t->timestamps();
    });
});

/** A business with every feature on except the ones listed. */
function whBusiness(array $off = []): Business
{
    $b = new class extends Business {
        public array $off = [];

        public function hasFeature(string $key): bool
        {
            return ! in_array($key, $this->off, true);
        }
    };
    $b->off = $off;
    $b->forceFill(['id' => 7, 'name' => 'ABC Solution']);

    return $b;
}

function whHook(array $events, array $extra = []): Webhook
{
    return Webhook::create($extra + [
        'business_id' => 7,
        'name'        => 'Order sync',
        'url'         => 'https://hooks.example.com/zeebroo',
        'secret'      => 'test-secret',
        'events'      => $events,
        'is_active'   => true,
    ]);
}

it('keeps the keys webhooks already store', function () {
    $keys = array_keys(WebhookEvents::all());
    foreach (['sale.created', 'sale.voided', 'sale.refunded', 'invoice.created', 'invoice.paid', 'product.created',
              'product.updated', 'stock.updated', 'grn.created', 'customer.created', 'order.created'] as $old) {
        expect($keys)->toContain($old);
    }
    expect($keys)->toHaveCount(count(array_unique($keys)));
});

it('only lists groups for features that are on', function () {
    $groups = collect(WebhookEvents::groupsFor(whBusiness(['restaurant', 'crm'])))->pluck('feature');

    expect($groups)->toContain('point_of_sale')
        ->and($groups)->not->toContain('restaurant')
        ->and($groups)->not->toContain('crm')
        ->and(WebhookEvents::enabledFor(whBusiness(['restaurant'])))->not->toHaveKey('restaurant.order.created');
});

it('posts a signed event to webhooks that listen for it', function () {
    Http::fake(['*' => Http::response('ok', 200)]);
    $hook = whHook(['sale.created']);
    whHook(['invoice.paid'], ['url' => 'https://other.example.com/hook']);

    BusinessEvent::fire('sale.created', whBusiness(), ['sale' => ['id' => 55, 'total' => 1200.0]]);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $r) {
        $body = json_decode($r->body(), true);
        $expected = 'sha256='.hash_hmac('sha256', $r->header('X-Zeebroo-Timestamp')[0].'.'.$r->body(), 'test-secret');

        return $r->url() === 'https://hooks.example.com/zeebroo'
            && $r->header('X-Zeebroo-Event')[0] === 'sale.created'
            && $r->header('X-Zeebroo-Signature')[0] === $expected
            && $body['event'] === 'sale.created'
            && $body['business']['id'] === 7
            && $body['data']['sale']['id'] === 55
            && ! isset($body['data']['event']);
    });

    $hook->refresh();
    expect($hook->last_triggered_at)->not->toBeNull()->and($hook->failure_count)->toBe(0);
});

it('sends nothing while the feature is off or the webhook is paused', function () {
    Http::fake();
    whHook(['restaurant.order.created']);
    whHook(['sale.created'], ['is_active' => false]);

    BusinessEvent::fire('restaurant.order.created', whBusiness(['restaurant']), ['order' => ['id' => 1]]);
    BusinessEvent::fire('sale.created', whBusiness(), ['sale' => ['id' => 1]]);

    Http::assertNothingSent();
});

it('turns a webhook off after too many failed deliveries in a row', function () {
    $hook = whHook(['sale.created'], ['failure_count' => Webhook::MAX_FAILURES - 1]);
    $dispatcher = app(WebhookDispatcher::class);

    $dispatcher->record($hook, false);
    expect($hook->fresh()->is_active)->toBeFalse()->and($hook->fresh()->failure_count)->toBe(Webhook::MAX_FAILURES);

    $dispatcher->record($hook, true);
    expect($hook->fresh()->failure_count)->toBe(0);
});

it('keeps the reason of the last failure and clears it on a good send', function () {
    $hook = whHook(['sale.created']);
    $dispatcher = app(WebhookDispatcher::class);

    $dispatcher->record($hook, false, 'Your server answered with HTTP 500.');
    $fresh = $hook->fresh();
    expect($fresh->failure_count)->toBe(1)
        ->and($fresh->last_error)->toBe('Your server answered with HTTP 500.')
        ->and($fresh->last_failed_at)->not->toBeNull()
        ->and($fresh->disabled_at)->toBeNull()
        ->and($fresh->is_active)->toBeTrue();

    $dispatcher->record($hook, true);
    $fresh = $hook->fresh();
    expect($fresh->failure_count)->toBe(0)
        ->and($fresh->last_error)->toBeNull()
        ->and($fresh->last_failed_at)->toBeNull();
});

it('tells the owner once when a webhook turns itself off', function () {
    $hook = whHook(['sale.created'], ['failure_count' => Webhook::MAX_FAILURES - 1]);
    $hook->setRelation('business', whBusiness());
    $dispatcher = app(WebhookDispatcher::class);

    $dispatcher->record($hook, false, 'Could not reach your server.');
    // A retry still in flight fails after it was turned off: no second notification
    $dispatcher->record($hook, false, 'Could not reach your server.');

    $fresh = $hook->fresh();
    expect($fresh->is_active)->toBeFalse()->and($fresh->disabled_at)->not->toBeNull();

    $bell = Modules\Pos\Models\PosNotification::where('type', 'webhook_disabled')->sole();
    expect($bell->title)->toBe('Webhook "Order sync" was turned off')
        ->and($bell->message)->toContain('Last reason: Could not reach your server.')
        ->and($bell->payload['webhook_id'])->toBe($hook->id);
});

it('makes the notification unread again when the webhook turns off a second time', function () {
    $hook = whHook(['sale.created'], ['failure_count' => Webhook::MAX_FAILURES - 1]);
    $hook->setRelation('business', whBusiness());
    $dispatcher = app(WebhookDispatcher::class);

    $dispatcher->record($hook, false, 'Could not reach your server.');
    Modules\Pos\Models\PosNotification::query()->update(['read_at' => now()]);

    $hook->forceFill(['is_active' => true, 'failure_count' => Webhook::MAX_FAILURES - 1] + Webhook::CLEAR_FAILURE)->save();
    $dispatcher->record($hook, false, 'Your server answered with HTTP 500.');

    $bell = Modules\Pos\Models\PosNotification::where('type', 'webhook_disabled')->sole();
    expect($bell->read_at)->toBeNull()->and($bell->message)->toContain('HTTP 500');
});

it('turns the failure reason into plain words', function (string $curl, string $words) {
    expect(app(WebhookDispatcher::class)->reasonFor($curl))->toContain($words);
})->with([
    ['cURL error 6: Could not resolve host: nope.example', 'Could not find this address'],
    ['cURL error 7: Failed to connect to 10.0.0.1 port 80: Connection refused', 'refused the connection'],
    ['cURL error 60: SSL certificate problem: self-signed certificate', 'SSL certificate'],
    ['cURL error 28: Operation timed out after 10001 milliseconds', 'did not answer within 10 seconds'],
    ['something else', 'Could not reach your server.'],
]);

it('says a redirect is not followed', function () {
    Http::fake(['*' => Http::response('', 301, ['Location' => 'https://hooks.example.com/new'])]);
    $hook = whHook(['sale.created']);
    $dispatcher = app(WebhookDispatcher::class);

    $result = $dispatcher->send($hook, $dispatcher->testEnvelope(whBusiness()));

    expect($result['ok'])->toBeFalse()->and($result['error'])->toContain('redirect');
});

it('reports what the server answered to a test event', function () {
    Http::fake(['*' => Http::response('nope', 500)]);
    $hook = whHook(['sale.created']);
    $dispatcher = app(WebhookDispatcher::class);

    $result = $dispatcher->send($hook, $dispatcher->testEnvelope(whBusiness()));

    expect($result['ok'])->toBeFalse()->and($result['status'])->toBe(500);
    Http::assertSent(fn (Request $r) => $r->header('X-Zeebroo-Event')[0] === 'webhook.test');
});

it('logs every delivery with what was sent and the reply', function () {
    Http::fake(['*' => Http::response('{"received":true}', 200)]);
    $hook = whHook(['sale.created']);

    BusinessEvent::fire('sale.created', whBusiness(), ['sale' => ['id' => 9]]);

    $d = WebhookDelivery::sole();
    expect($d->webhook_id)->toBe($hook->id)
        ->and($d->status)->toBe('success')
        ->and($d->http_status)->toBe(200)
        ->and($d->attempts)->toBe(1)
        ->and($d->payload['data']['sale']['id'])->toBe(9)
        ->and($d->response_body)->toBe('{"received":true}')
        ->and($d->request_headers['X-Zeebroo-Delivery'])->toBe($d->delivery_uuid);
});

it('logs a failed delivery and cuts a long reply', function () {
    Http::fake(['*' => Http::response(str_repeat('x', 5000), 500)]);
    whHook(['sale.created']);

    BusinessEvent::fire('sale.created', whBusiness(), ['sale' => ['id' => 9]]);

    $d = WebhookDelivery::sole();
    expect($d->status)->toBe('failed')
        ->and($d->http_status)->toBe(500)
        ->and($d->error)->toContain('HTTP 500')
        ->and(strlen($d->response_body))->toBeLessThan(WebhookDelivery::RESPONSE_LIMIT + 10);
});

it('sends a delivery again with the same body and a new delivery id', function () {
    Http::fake(['*' => Http::sequence()->push('down', 503)->push('ok', 200)]);
    $hook = whHook(['sale.created']);
    BusinessEvent::fire('sale.created', whBusiness(), ['sale' => ['id' => 9]]);
    $first = WebhookDelivery::sole();
    $failuresBefore = $hook->fresh()->failure_count;

    $dispatcher = app(WebhookDispatcher::class);
    $again = $dispatcher->newDelivery($hook->fresh(), $first->payload, false, $first->id);
    $result = $dispatcher->attempt($hook->fresh(), $again, final: true, countFailure: false);

    expect($result['ok'])->toBeTrue()
        ->and($again->fresh()->redelivery_of)->toBe($first->id)
        ->and($again->fresh()->payload['id'])->toBe($first->payload['id'])
        ->and($again->delivery_uuid)->not->toBe($first->delivery_uuid)
        ->and($hook->fresh()->failure_count)->toBe(0)
        ->and($failuresBefore)->toBe(1);
});

it('prunes deliveries older than 30 days', function () {
    $hook = whHook(['sale.created']);
    $dispatcher = app(WebhookDispatcher::class);
    $old = $dispatcher->newDelivery($hook, ['event' => 'sale.created']);
    $old->forceFill(['created_at' => now()->subDays(31)])->save();
    $dispatcher->newDelivery($hook, ['event' => 'sale.created']);

    $this->artisan('developers:prune-webhook-deliveries')->assertSuccessful();

    expect(WebhookDelivery::count())->toBe(1);
});

// ── URL check: the same rule when saving and before every send ──
function whLiveDns(array $hosts): void
{
    Modules\Developers\Support\WebhookUrl::$strict = true;
    Modules\Developers\Support\WebhookUrl::$resolver = fn (string $host) => $hosts[$host] ?? [];
}

afterEach(function () {
    Modules\Developers\Support\WebhookUrl::$strict = false;
    Modules\Developers\Support\WebhookUrl::$resolver = null;
});

it('refuses private, local and unknown addresses on a live server', function (string $url, ?string $problem) {
    whLiveDns(['hooks.example.com' => ['93.184.216.34'], 'intranet.example.com' => ['10.0.0.5']]);

    expect(Modules\Developers\Support\WebhookUrl::problem($url))->toBe($problem);
})->with([
    ['https://hooks.example.com/zeebroo', null],
    ['http://hooks.example.com/zeebroo', null], // http is only a hint on the desktop
    ['http://127.0.0.1:4000/hook', Modules\Developers\Support\WebhookUrl::PRIVATE],
    ['http://localhost/hook', Modules\Developers\Support\WebhookUrl::NOT_FOUND],
    ['https://intranet.example.com/hook', Modules\Developers\Support\WebhookUrl::PRIVATE],
    ['http://169.254.169.254/latest', Modules\Developers\Support\WebhookUrl::PRIVATE],
    ['http://[::1]/hook', Modules\Developers\Support\WebhookUrl::PRIVATE],
    ['https://nope.invalid/hook', Modules\Developers\Support\WebhookUrl::NOT_FOUND],
    ['ftp://hooks.example.com/x', Modules\Developers\Support\WebhookUrl::NOT_A_URL],
]);

it('allows local addresses on local development', function () {
    expect(Modules\Developers\Support\WebhookUrl::problem('http://127.0.0.1:4000/hook'))->toBeNull();
});

it('does not send to a URL that became private after it was saved', function () {
    Http::fake();
    whLiveDns(['hooks.example.com' => ['192.168.1.20']]);
    $hook = whHook(['sale.created']);
    $dispatcher = app(WebhookDispatcher::class);

    $result = $dispatcher->send($hook, $dispatcher->testEnvelope(whBusiness()));

    expect($result['ok'])->toBeFalse()->and($result['error'])->toBe(Modules\Developers\Support\WebhookUrl::PRIVATE);
    Http::assertNothingSent();
});

it('gives the reason as a validation error', function () {
    whLiveDns([]);
    $v = Illuminate\Support\Facades\Validator::make(
        ['url' => 'http://10.1.2.3/hook'],
        ['url' => ['required', Modules\Developers\Support\WebhookUrl::rule()]],
    );

    expect($v->fails())->toBeTrue()->and($v->errors()->first('url'))->toBe(Modules\Developers\Support\WebhookUrl::PRIVATE);
});

// ── stock.low / stock.out ──
it('fires only when stock crosses the limit going down', function (float $before, float $after, ?string $event) {
    expect(Modules\Developers\Support\StockLevelEvents::eventFor($before, $after))->toBe($event);
})->with([
    [8, 5, 'stock.low'],
    [6, 1, 'stock.low'],
    [8, 0, 'stock.out'],
    [3, 0, 'stock.out'],
    [3, 2, null],        // already low
    [8, 6, null],        // still above the limit
    [0, 0, null],
    [2, 9, null],        // refill
    [5, 4, null],        // 5 is already low
]);

function whStockProduct(): Modules\Product\Models\Product
{
    $p = new Modules\Product\Models\Product();
    $p->forceFill(['id' => 31, 'business_id' => 7, 'name' => 'Widget', 'sku' => 'WID-1', 'branch_id' => 2, 'parent_product_id' => null]);
    $p->setRelation('business', whBusiness());

    return $p;
}

it('sends stock.low with the product and both quantities', function () {
    $sent = [];
    $this->mock(Modules\AutomationEditor\Services\AutomationRunnerService::class, function ($m) use (&$sent) {
        $m->shouldReceive('dispatch')->andReturnUsing(function ($event, $business, $payload) use (&$sent) {
            $sent[] = [$event, $payload];
        });
    });

    Modules\Developers\Support\StockLevelEvents::changed(whStockProduct(), 7, 4);

    expect($sent)->toHaveCount(1)
        ->and($sent[0][0])->toBe('stock.low')
        ->and($sent[0][1]['product'])->toMatchArray(['id' => 31, 'name' => 'Widget', 'sku' => 'WID-1', 'branch_id' => 2])
        ->and($sent[0][1]['stock'])->toBe(['qty_before' => 7.0, 'qty_after' => 4.0, 'threshold' => 5]);
});

it('sends nothing when the save that lowered stock is rolled back', function () {
    $sent = 0;
    $this->mock(Modules\AutomationEditor\Services\AutomationRunnerService::class, function ($m) use (&$sent) {
        $m->shouldReceive('dispatch')->andReturnUsing(function () use (&$sent) { $sent++; });
    });

    Illuminate\Support\Facades\DB::beginTransaction();
    Modules\Developers\Support\StockLevelEvents::changed(whStockProduct(), 7, 0);
    Illuminate\Support\Facades\DB::rollBack();
    expect($sent)->toBe(0);

    Illuminate\Support\Facades\DB::transaction(fn () => Modules\Developers\Support\StockLevelEvents::changed(whStockProduct(), 7, 0));
    expect($sent)->toBe(1);
});

it('does not queue stock events when Stock Management is off', function () {
    Http::fake();
    whHook(['stock.low']);

    app(WebhookDispatcher::class)->dispatch('stock.low', whBusiness(['stock_management']), ['product' => ['id' => 1]]);

    expect(WebhookDelivery::count())->toBe(0);
});

// ── Example bodies for the event picker ──
it('shows the latest real body of an event first', function () {
    Http::fake(['*' => Http::response('ok', 200)]);
    whHook(['sale.created']);
    $dispatcher = app(WebhookDispatcher::class);
    $dispatcher->dispatch('sale.created', whBusiness(), ['sale' => ['id' => 9001, 'reference' => 'S-9001']]);

    $sample = $dispatcher->sampleFor(whBusiness(), 'sale.created');

    expect($sample['source'])->toBe('delivery')
        ->and($sample['sent_at'])->not->toBeNull()
        ->and($sample['body']['data']['sale']['id'])->toBe(9001);
});

it('falls back to a written sample, then to an empty body', function () {
    $dispatcher = app(WebhookDispatcher::class);

    $written = $dispatcher->sampleFor(whBusiness(), 'invoice.paid');
    expect($written['source'])->toBe('sample')
        ->and($written['body']['event'])->toBe('invoice.paid')
        ->and($written['body']['business'])->toBe(['id' => 7, 'name' => 'ABC Solution'])
        ->and($written['body']['data']['invoice']['status'])->toBe('paid');

    $empty = $dispatcher->sampleFor(whBusiness(), 'gift_card.issued');
    expect($empty['source'])->toBe('empty')->and($empty['body']['data'])->toBe([]);

    expect($dispatcher->sampleFor(whBusiness(), 'nope.event'))->toBeNull();
});

it('only has written samples for events in the catalog', function () {
    $known = array_keys(WebhookEvents::all());
    foreach (array_keys(Modules\Developers\Support\WebhookEventSamples::all()) as $event) {
        expect($known)->toContain($event);
    }
    expect(Modules\Developers\Support\WebhookEventSamples::all())->toHaveCount(20);
});

/** Keys of an array, nested, e.g. ["sale", "sale.id", "sale.items.0.name"]. */
function whKeyPaths(array $a, string $prefix = ''): array
{
    $out = [];
    foreach ($a as $k => $v) {
        $path = $prefix === '' ? (string) $k : $prefix.'.'.$k;
        $out[] = $path;
        if (is_array($v)) {
            $out = array_merge($out, whKeyPaths($v, $path));
        }
    }
    sort($out);

    return $out;
}

it('has the same fields in the sale and invoice samples as the real bodies', function () {
    $customer = (new Modules\Pos\Models\Customer())->forceFill(['id' => 1, 'name' => 'A', 'email' => 'a@x.test', 'phone' => '1']);

    $item = (new Modules\Pos\Models\SaleItem())->forceFill(['product_id' => 1, 'product_name' => 'P', 'quantity' => 1, 'unit_sell_price' => 1, 'line_total' => 1]);
    $sale = (new Modules\Pos\Models\Sale())->forceFill(['id' => 1, 'sale_number' => 'S-1', 'total' => 1, 'subtotal' => 1, 'payment_method' => 'cash', 'status' => 'completed']);
    $sale->created_at = now();
    $sale->setRelation('customer', $customer)->setRelation('items', collect([$item]));
    $saleReal = (fn ($s) => $this->salePayload($s))->call(app(Modules\Pos\Services\SaleService::class), $sale);
    unset($saleReal['event']); // the envelope moves it to the top level

    $invoice = (new Modules\Sales\Models\Invoice())->forceFill(['id' => 1, 'invoice_number' => 'I-1', 'total' => 1, 'subtotal' => 1, 'tax_amount' => 0, 'discount_amount' => 0, 'status' => 'sent', 'issue_date' => '2026-12-22']);
    $invoice->created_at = now();
    $invoice->setRelation('customer', $customer);
    $invoiceReal = (fn ($i) => $this->invoicePayload($i))->call(app(Modules\Sales\Services\InvoiceService::class), $invoice);
    unset($invoiceReal['event']);

    $samples = Modules\Developers\Support\WebhookEventSamples::all();
    // The written sample has two items; the real one built here has one
    $sampleSale = $samples['sale.created'];
    $sampleSale['sale']['items'] = [$sampleSale['sale']['items'][0]];

    expect(whKeyPaths($sampleSale))->toBe(whKeyPaths($saleReal))
        ->and(whKeyPaths($samples['invoice.created']))->toBe(whKeyPaths($invoiceReal));
});

it('has the same fields in the stock samples as StockLevelEvents sends', function () {
    $sent = [];
    $this->mock(Modules\AutomationEditor\Services\AutomationRunnerService::class, function ($m) use (&$sent) {
        $m->shouldReceive('dispatch')->andReturnUsing(function ($event, $business, $payload) use (&$sent) { $sent[$event] = $payload; });
    });
    Modules\Developers\Support\StockLevelEvents::changed(whStockProduct(), 7, 4);
    Modules\Developers\Support\StockLevelEvents::changed(whStockProduct(), 7, 0);

    $samples = Modules\Developers\Support\WebhookEventSamples::all();
    foreach (['stock.low', 'stock.out'] as $event) {
        $real = $sent[$event];
        unset($real['event']);
        expect(whKeyPaths($samples[$event]))->toBe(whKeyPaths($real));
    }
});

// ── Copy as cURL ──
it('builds a cURL command with the exact body that was signed', function () {
    Http::fake(['*' => Http::response('ok', 200)]);
    $hook = whHook(['sale.created']);
    $dispatcher = app(WebhookDispatcher::class);
    $dispatcher->dispatch('sale.created', whBusiness(), ['customer' => ['name' => "O'Brien"], 'total' => 4.0, 'url' => 'https://x.test/a']);
    $delivery = WebhookDelivery::sole();

    $curl = $dispatcher->curlFor($hook, $delivery);

    $headers = $delivery->request_headers;
    expect($curl)->toStartWith("curl -X POST 'https://hooks.example.com/zeebroo'")
        ->and($curl)->toContain("-H 'X-Zeebroo-Signature: ".$headers['X-Zeebroo-Signature']."'")
        ->and($curl)->not->toContain('test-secret');

    // Undo the shell quoting of --data-raw and check the signature still matches
    preg_match("/--data-raw '(.*)'$/s", $curl, $m);
    $body = str_replace("'\\''", "'", $m[1]);
    $expected = 'sha256='.hash_hmac('sha256', $headers['X-Zeebroo-Timestamp'].'.'.$body, 'test-secret');
    expect($headers['X-Zeebroo-Signature'])->toBe($expected)
        ->and($body)->toContain("O'Brien")
        ->and($body)->toBe($dispatcher->encode((array) $delivery->payload));
});

// ── Custom headers ──
it('refuses headers that break the rules', function (array $headers, string $message) {
    expect(fn () => Modules\Developers\Support\WebhookHeaders::resolve($headers))
        ->toThrow(Illuminate\Validation\ValidationException::class, $message);
})->with([
    [[['name' => 'X-Zeebroo-Event', 'value' => 'x']], "can't be changed"],
    [[['name' => 'content-type', 'value' => 'text/plain']], "can't be changed"],
    [[['name' => 'Host', 'value' => 'evil.test']], "can't be changed"],
    [[['name' => 'X-Key', 'value' => "a\r\nX-Other: b"]], "can't have line breaks"],
    [[['name' => 'Bad Name', 'value' => 'x']], 'not a valid header name'],
    [[['name' => 'X-Key', 'value' => 'a'], ['name' => 'x-key', 'value' => 'b']], 'added twice'],
    [array_fill(0, 6, ['name' => 'X-A', 'value' => 'a']), 'at most 5'],
    [[['name' => 'X-Key', 'value' => '  ']], 'Enter a value'],
    [[['name' => 'X-Key', 'keep' => 'X-Gone']], 'Enter a value'],
]);

it('keeps a saved value when the row has none, also after a rename', function () {
    $saved = [['name' => 'Authorization', 'value' => 'Bearer secret-token-1234']];

    $out = Modules\Developers\Support\WebhookHeaders::resolve([
        ['name' => 'Authorization', 'keep' => 'Authorization'],
        ['name' => 'X-Api-Key', 'value' => 'k-999'],
    ], $saved);
    expect($out)->toBe([
        ['name' => 'Authorization', 'value' => 'Bearer secret-token-1234'],
        ['name' => 'X-Api-Key', 'value' => 'k-999'],
    ]);

    $renamed = Modules\Developers\Support\WebhookHeaders::resolve([['name' => 'X-Auth', 'keep' => 'Authorization']], $saved);
    expect($renamed)->toBe([['name' => 'X-Auth', 'value' => 'Bearer secret-token-1234']]);
});

it('stores header values encrypted and shows them masked', function () {
    $hook = whHook(['sale.created'], ['custom_headers' => [['name' => 'Authorization', 'value' => 'Bearer secret-token-1234']]]);

    $raw = Illuminate\Support\Facades\DB::table('developer_webhooks')->where('id', $hook->id)->value('custom_headers');
    expect($raw)->not->toContain('secret-token')
        ->and($hook->fresh()->custom_headers[0]['value'])->toBe('Bearer secret-token-1234')
        ->and($hook->fresh()->toArray())->not->toHaveKey('custom_headers')
        ->and(Modules\Developers\Support\WebhookHeaders::hints($hook->fresh()->custom_headers))
            ->toBe([['name' => 'Authorization', 'hint' => '••••1234']])
        ->and(Modules\Developers\Support\WebhookHeaders::mask('short'))->toBe('••••');
});

it('sends custom headers, keeps ours on top and masks them in the log', function () {
    Http::fake(['*' => Http::response('ok', 200)]);
    // Saved straight to the model, past the rules, to prove ours still win
    $hook = whHook(['sale.created'], ['custom_headers' => [
        ['name' => 'Authorization', 'value' => 'Bearer secret-token-1234'],
        ['name' => 'X-Zeebroo-Event', 'value' => 'fake.event'],
    ]]);

    app(WebhookDispatcher::class)->dispatch('sale.created', whBusiness(), ['sale' => ['id' => 1]]);

    Http::assertSent(fn (Request $r) => $r->header('Authorization')[0] === 'Bearer secret-token-1234'
        && $r->header('X-Zeebroo-Event') === ['sale.created']);

    $logged = WebhookDelivery::sole()->request_headers;
    expect($logged['Authorization'])->toBe('••••1234')
        ->and($logged['X-Zeebroo-Event'])->toBe('sale.created')
        ->and(json_encode($logged))->not->toContain('secret-token');
});

it('puts the real header values back in the cURL command', function () {
    Http::fake(['*' => Http::response('ok', 200)]);
    $hook = whHook(['sale.created'], ['custom_headers' => [['name' => 'Authorization', 'value' => 'Bearer secret-token-1234']]]);
    $dispatcher = app(WebhookDispatcher::class);
    $dispatcher->dispatch('sale.created', whBusiness(), ['sale' => ['id' => 1]]);
    $delivery = WebhookDelivery::sole();

    // Changed after the delivery: the command uses today's value
    $hook->update(['custom_headers' => [['name' => 'Authorization', 'value' => 'Bearer new-token-5678']]]);
    $curl = $dispatcher->curlFor($hook->fresh(), $delivery);

    expect($curl)->toContain("-H 'Authorization: Bearer new-token-5678'")
        ->and($curl)->not->toContain('••••');
});
