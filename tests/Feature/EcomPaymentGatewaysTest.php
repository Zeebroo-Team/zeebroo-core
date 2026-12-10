<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\Gateways\CybersourceGateway;
use Modules\Ecommerce\Services\Gateways\DirectPayGateway;
use Modules\Ecommerce\Services\Gateways\GenieGateway;
use Modules\Ecommerce\Services\Gateways\MpgsGateway;
use Modules\Ecommerce\Services\Gateways\OnePayGateway;
use Modules\Ecommerce\Services\Gateways\PaymentsLkGateway;
use Modules\Ecommerce\Services\Gateways\PayPalGateway;
use Modules\Ecommerce\Services\Gateways\WebxpayGateway;

// Online payment gateways: PayPal, Mastercard Gateway (MPGS) banks and Cybersource banks.
beforeEach(function () {
    Schema::create('ecom_orders', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('order_no', 30);
        $t->string('access_token', 64)->nullable();
        $t->string('customer_name', 150);
        $t->string('customer_email', 150)->nullable();
        $t->string('customer_phone', 40);
        $t->string('shipping_address', 500);
        $t->string('shipping_city', 120)->nullable();
        $t->string('status', 20)->default('pending');
        $t->string('payment_method', 20)->default('cod');
        $t->string('payment_status', 20)->default('unpaid');
        $t->string('payment_reference', 191)->nullable();
        $t->timestamp('paid_at')->nullable();
        $t->decimal('total', 14, 2)->default(0);
        $t->text('internal_note')->nullable();
        $t->timestamp('placed_at')->nullable();
        $t->timestamps();
    });
});

function gwStore(string $currency = 'LKR'): Store
{
    return new Store(['business_id' => 1, 'name' => 'ABC Solution', 'slug' => 'abc-solution', 'currency' => $currency]);
}

function gwOrder(string $method, float $total = 1500): Order
{
    return Order::create([
        'business_id' => 1, 'order_no' => 'WEB-000001', 'access_token' => str_repeat('a', 48),
        'customer_name' => 'Nimal Perera', 'customer_email' => 'nimal@example.com', 'customer_phone' => '0771234567',
        'shipping_address' => '12 Main Street', 'shipping_city' => 'Kandy', 'payment_method' => $method, 'total' => $total,
    ]);
}

function gwRow(string $key, array $creds, bool $sandbox = true): PaymentGateway
{
    return new PaymentGateway(['business_id' => 1, 'gateway' => $key, 'is_enabled' => true, 'is_sandbox' => $sandbox, 'credentials' => $creds]);
}

it('describes every gateway fully and without em dashes', function () {
    foreach (PaymentGateway::CATALOG as $key => $meta) {
        expect($meta)->toHaveKeys(['driver', 'group', 'name', 'description', 'icon', 'public', 'secret', 'labels', 'help'])
            ->and(array_keys($meta['labels']))->toEqualCanonicalizing([...$meta['public'], ...$meta['secret']])
            ->and(strlen($key))->toBeLessThanOrEqual(20);
        expect(json_encode([$meta['name'], $meta['description'], $meta['labels'], $meta['help']], JSON_UNESCAPED_UNICODE))->not->toContain('—');
    }
    expect(Order::onlineMethods())->toContain('paypal', 'combank', 'combank_cs', 'sampath', 'hnb', 'seylan', 'dfcc')
        ->and(Order::paymentMethods())->toContain('cod', 'bank_transfer', 'stripe');
});

it('only accepts Mastercard gateway hosts for MPGS banks', function () {
    expect(MpgsGateway::host('https://cbcmpgs.gateway.mastercard.com/'))->toBe('https://cbcmpgs.gateway.mastercard.com')
        ->and(MpgsGateway::host('cbcmpgs.gateway.mastercard.com/api'))->toBe('https://cbcmpgs.gateway.mastercard.com')
        ->and(MpgsGateway::host('http://cbcmpgs.gateway.mastercard.com'))->toBeNull()
        ->and(MpgsGateway::host('https://evil.com/x.mastercard.com'))->toBeNull()
        ->and(MpgsGateway::host('https://mastercard.com.evil.com'))->toBeNull()
        ->and(MpgsGateway::host('https://127.0.0.1'))->toBeNull();
});

it('only offers PayPal for currencies PayPal takes', function () {
    expect(PayPalGateway::supportsCurrency('USD'))->toBeTrue()
        ->and(PayPalGateway::supportsCurrency('lkr'))->toBeFalse()
        ->and(PayPalGateway::amount(1234.5, 'USD'))->toBe('1234.50')
        ->and(PayPalGateway::amount(1234.5, 'JPY'))->toBe('1235');
});

it('creates a PayPal order and captures it on return', function () {
    Http::fake([
        '*/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
        '*/v2/checkout/orders' => Http::response(['id' => 'PP-1', 'links' => [['rel' => 'payer-action', 'href' => 'https://paypal.test/approve']]], 201),
        '*/v2/checkout/orders/PP-1/capture' => Http::response(['id' => 'PP-1', 'status' => 'COMPLETED', 'purchase_units' => [[
            'payments' => ['captures' => [['id' => 'CAP-9', 'status' => 'COMPLETED', 'custom_id' => '1', 'amount' => ['currency_code' => 'USD', 'value' => '25.00']]]],
        ]]], 201),
    ]);
    $g     = gwRow('paypal', ['client_id' => 'cid', 'client_secret' => 'sec']);
    $order = gwOrder('paypal', 25);
    $out   = (new PayPalGateway)->start($g, gwStore('USD'), $order, 'USD', 'https://shop.test/return');

    expect($out)->toBe(['redirect_url' => 'https://paypal.test/approve'])
        ->and($order->fresh()->payment_reference)->toBe('PP-1')
        ->and((new PayPalGateway)->capture($g, gwStore('USD'), $order->fresh(), 'PP-1'))->toBe('CAP-9')
        ->and((new PayPalGateway)->capture($g, gwStore('USD'), $order->fresh(), 'PP-OTHER'))->toBeNull();

    Http::assertSent(fn ($r) => str_contains($r->url(), 'api-m.sandbox.paypal.com/v2/checkout/orders')
        && ($r['purchase_units'][0]['amount'] ?? null) === ['currency_code' => 'USD', 'value' => '25.00']);
});

it('does not mark a PayPal order paid when the captured amount differs', function () {
    Http::fake([
        '*/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
        '*/capture' => Http::response(['status' => 'COMPLETED', 'purchase_units' => [[
            'payments' => ['captures' => [['id' => 'CAP-9', 'status' => 'COMPLETED', 'custom_id' => '1', 'amount' => ['currency_code' => 'USD', 'value' => '1.00']]]],
        ]]], 201),
    ]);
    $order = gwOrder('paypal', 25);
    $order->update(['payment_reference' => 'PP-1']);

    expect((new PayPalGateway)->capture(gwRow('paypal', ['client_id' => 'c', 'client_secret' => 's']), gwStore('USD'), $order, 'PP-1'))->toBeNull();
});

it('starts an MPGS hosted checkout and confirms the capture with Retrieve Order', function () {
    Http::fake([
        'https://cbcmpgs.gateway.mastercard.com/api/rest/version/100/merchant/TESTM1/session' => Http::response(['result' => 'SUCCESS', 'session' => ['id' => 'SESSION0001'], 'successIndicator' => 'abc']),
        'https://cbcmpgs.gateway.mastercard.com/api/rest/version/100/merchant/TESTM1/order/WEB-000001' => Http::response([
            'status' => 'CAPTURED', 'currency' => 'LKR', 'totalCapturedAmount' => 1500,
            'transaction' => [['transaction' => ['receipt' => 'RCPT-77']]],
        ]),
    ]);
    $g     = gwRow('combank', ['gateway_url' => 'https://cbcmpgs.gateway.mastercard.com', 'merchant_id' => 'TESTM1', 'api_password' => 'pw']);
    $order = gwOrder('combank');
    $out   = (new MpgsGateway)->start($g, gwStore(), $order, 'LKR', 'https://shop.test/return');

    expect($out['redirect_url'])->toContain('/shop/abc-solution/pay/' . $order->access_token)
        ->and($order->fresh()->payment_reference)->toBe('SESSION0001')
        ->and((new MpgsGateway)->pageData($g, $order->fresh())['scriptUrl'])->toBe('https://cbcmpgs.gateway.mastercard.com/static/checkout/checkout.min.js')
        ->and((new MpgsGateway)->confirm($g, gwStore(), $order))->toBe('RCPT-77');

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/session') && $r['apiOperation'] === 'INITIATE_CHECKOUT'
        && $r['order']['amount'] === '1500.00' && $r->hasHeader('Authorization', 'Basic ' . base64_encode('merchant.TESTM1:pw')));
});

it('does not confirm an MPGS order that is not fully captured', function () {
    Http::fake(['*' => Http::response(['status' => 'AUTHORIZED', 'currency' => 'LKR', 'totalCapturedAmount' => 0])]);
    $g = gwRow('seylan', ['gateway_url' => 'https://x.gateway.mastercard.com', 'merchant_id' => 'M', 'api_password' => 'pw']);

    expect((new MpgsGateway)->confirm($g, gwStore(), gwOrder('seylan')))->toBeNull();
});

it('builds the OnePay hash and E.164 phone numbers', function () {
    expect(OnePayGateway::hash('APP1', 'LKR', '1500.00', 'SALT'))->toBe(hash('sha256', 'APP1LKR1500.00SALT'))
        ->and(OnePayGateway::phone('077 123 4567'))->toBe('+94771234567')
        ->and(OnePayGateway::phone('771234567'))->toBe('+94771234567')
        ->and(OnePayGateway::phone('+94 77 123 4567'))->toBe('+94771234567')
        ->and(OnePayGateway::supportsCurrency('lkr'))->toBeTrue()
        ->and(OnePayGateway::supportsCurrency('NZD'))->toBeFalse();
});

it('creates a OnePay checkout link and confirms it with the status API', function () {
    Http::fake([
        'https://api.onepay.lk/v3/checkout/link/' => Http::response(['status' => 200, 'data' => [
            'ipg_transaction_id' => 'OPTX1', 'gateway' => ['redirect_url' => 'https://gateway.onepay.lk/pay/OPTX1'],
        ]]),
        'https://api.onepay.lk/v3/transaction/status/' => Http::response(['status' => 200, 'data' => [
            'status' => true, 'ipg_transaction_id' => 'OPTX1', 'amount' => 1500, 'currency' => 'LKR', 'paid_on' => '2026-12-10 10:00:00',
        ]]),
    ]);
    $g     = gwRow('onepay', ['app_id' => 'APP1', 'app_token' => 'TOKEN1', 'hash_salt' => 'SALT']);
    $order = gwOrder('onepay');
    $out   = (new OnePayGateway)->start($g, gwStore(), $order, 'LKR', 'https://shop.test/return');

    expect($out)->toBe(['redirect_url' => 'https://gateway.onepay.lk/pay/OPTX1'])
        ->and($order->fresh()->payment_reference)->toBe('OPTX1')
        ->and((new OnePayGateway)->confirm($g, gwStore(), $order->fresh()))->toBe('OPTX1');

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/checkout/link/')
        && $r->hasHeader('Authorization', 'TOKEN1')
        && $r['amount'] === '1500.00' && $r['reference'] === 'WEB-000001'
        && $r['customer_phone_number'] === '+94771234567'
        && $r['hash'] === hash('sha256', 'APP1LKR1500.00SALT'));
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v3/transaction/status/') && $r['onepay_transaction_id'] === 'OPTX1');
});

it('refuses a OnePay checkout it could never confirm (no transaction id)', function () {
    Http::fake(['*' => Http::response(['data' => ['gateway' => ['redirect_url' => 'https://x']]])]);
    $g = gwRow('onepay', ['app_id' => 'APP1', 'app_token' => 'T', 'hash_salt' => 'S']);

    expect(fn () => (new OnePayGateway)->start($g, gwStore(), gwOrder('onepay'), 'LKR', 'https://shop.test/r'))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('does not confirm unpaid or short OnePay payments', function () {
    $g     = gwRow('onepay', ['app_id' => 'APP1', 'app_token' => 'T', 'hash_salt' => 'S']);
    $order = gwOrder('onepay');
    $order->update(['payment_reference' => 'OPTX1']);
    Http::fake(['*' => Http::sequence()
        ->push(['data' => ['status' => false, 'amount' => 1500, 'currency' => 'LKR']])
        ->push(['data' => ['status' => true, 'amount' => 10, 'currency' => 'LKR']])]);
    expect((new OnePayGateway)->confirm($g, gwStore(), $order))->toBeNull()
        ->and((new OnePayGateway)->confirm($g, gwStore(), $order))->toBeNull();
});

/**
 * A test-only RSA pair standing in for WEBXPAY's keys: [public PEM, private key].
 * Fixed files, because openssl_pkey_new() needs an openssl.cnf that Windows PHP often lacks.
 */
function webxKeys(string $which = 'a'): array
{
    $pk = openssl_pkey_get_private(file_get_contents(base_path("tests/Fixtures/test-rsa-{$which}.pem")));

    return [openssl_pkey_get_details($pk)['key'], $pk];
}

/** What WEBXPAY posts back: payment plain text, signed with WEBXPAY's private key. */
function webxReturn($private, string $plain): array
{
    openssl_private_encrypt($plain, $sig, $private);

    return ['payment' => base64_encode($plain), 'signature' => base64_encode($sig), 'custom_fields' => base64_encode('WEB-000001')];
}

it('accepts a WEBXPAY public key pasted with or without the PEM lines', function () {
    [$pem] = webxKeys();
    $body  = trim(preg_replace('/-----[A-Z ]+-----/', '', $pem));

    expect(WebxpayGateway::normalizeKey($pem))->toBe(trim($pem))
        ->and(WebxpayGateway::normalizeKey($body))->not->toBeNull()
        ->and(WebxpayGateway::normalizeKey('not a key'))->toBeNull();
});

it('encrypts the WEBXPAY payment field with the merchant public key', function () {
    [$pem, $private] = webxKeys();
    $g     = gwRow('webxpay', ['public_key' => $pem, 'secret_key' => 'SK-1']);
    $order = gwOrder('webxpay', 2567.5);
    $form  = (new WebxpayGateway)->start($g, gwStore(), $order, 'LKR')['form'];

    openssl_private_decrypt(base64_decode($form['fields']['payment']), $plain, $private);
    expect($form['action'])->toBe('https://stagingxpay.info/index.php?route=checkout/billing')
        ->and($plain)->toBe($order->id . '|2567.50')
        ->and($form['fields']['secret_key'])->toBe('SK-1')
        ->and($form['fields']['contact_number'])->toBe('0771234567')
        ->and($form['fields']['process_currency'])->toBe('LKR');
});

/** Gateway settings table + a store whose business is loaded, for service-level tests. */
function gwServiceStore(): Store
{
    Schema::create('ecom_payment_gateways', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('gateway', 30);
        $t->boolean('is_enabled')->default(false);
        $t->boolean('is_sandbox')->default(true);
        $t->text('credentials')->nullable();
        $t->timestamps();
    });
    $store = gwStore();
    $store->setRelation('business', (new \Modules\Business\Models\Business)->forceFill(['id' => 1]));

    return $store;
}

it('marks a WEBXPAY order paid only from a correctly signed approved response', function () {
    $store = gwServiceStore();
    [$pem, $private] = webxKeys();
    gwRow('webxpay', ['public_key' => $pem, 'secret_key' => 'SK-1'])->save();
    $order   = gwOrder('webxpay', 1500);
    $service = app(\Modules\Ecommerce\Services\PaymentGatewayService::class);

    // Forged: signed with a different key.
    [, $other] = webxKeys('b');
    expect($service->handleWebxpayReturn($store, webxReturn($other, "{$order->id}|T1|2026-12-10 10:00:00|0|Approved|34|1500|1500")))->toBeNull();

    // Declined: order found, stays unpaid, note added.
    $declined = $service->handleWebxpayReturn($store, webxReturn($private, "{$order->id}|T1|2026-12-10 10:00:00|15|No such issuer|34|1500|0"));
    expect($declined->fresh()->payment_status)->toBe('unpaid')
        ->and($declined->fresh()->internal_note)->toContain('No such issuer');

    // Approved but for a different amount: not paid.
    $service->handleWebxpayReturn($store, webxReturn($private, "{$order->id}|T1|2026-12-10 10:00:00|0|Approved|34|10|10"));
    expect($order->fresh()->payment_status)->toBe('unpaid');

    // Approved for the full amount.
    $service->handleWebxpayReturn($store, webxReturn($private, "{$order->id}|T372016I24522|2026-12-10 10:00:00|0|Approved|34|1500|1500"));
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->payment_reference)->toBe('T372016I24522');
});

it('signs the DirectPay form with the merchant private key in the documented field order', function () {
    [$merchantPub] = webxKeys('a');
    $privatePem    = file_get_contents(base_path('tests/Fixtures/test-rsa-a.pem'));
    $g     = gwRow('directpay', ['merchant_id' => 'MID001', 'api_key' => 'API1', 'private_key' => $privatePem, 'public_key' => $merchantPub]);
    $order = gwOrder('directpay');
    $form  = (new DirectPayGateway)->start($g, gwStore(), $order, 'LKR', 'https://shop.test/return')['form'];
    $f     = $form['fields'];

    $signed = $f['_mId'] . $f['_amount'] . $f['_currency'] . $f['_pluginName'] . $f['_pluginVersion'] . $f['_returnUrl'] . $f['_cancelUrl']
        . $f['_orderId'] . $f['_reference'] . $f['_firstName'] . $f['_lastName'] . $f['_email'] . $f['_description'] . $f['api_key'] . $f['_responseUrl'];

    expect($form['action'])->toBe('https://testpay.directpay.lk/')
        ->and(openssl_verify($signed, base64_decode($f['signature']), $merchantPub, OPENSSL_ALGO_SHA256))->toBe(1)
        ->and($f['_amount'])->toBe('1500.00')
        ->and($f['_type'])->toBe('ONE_TIME')
        ->and($f['_responseUrl'])->toContain('/api/shop/abc-solution/directpay/notify');
});

it('marks a DirectPay order paid only from a result signed by DirectPay', function () {
    $store = gwServiceStore();
    [$directPayPub, $directPayPrivate] = webxKeys('b');
    [, $merchantPrivate] = webxKeys('a');
    gwRow('directpay', ['merchant_id' => 'MID001', 'api_key' => 'API1', 'public_key' => $directPayPub,
        'private_key' => file_get_contents(base_path('tests/Fixtures/test-rsa-a.pem'))])->save();
    $order   = gwOrder('directpay');
    $service = app(\Modules\Ecommerce\Services\PaymentGatewayService::class);
    $post    = function ($key, string $status, string $desc) use ($order) {
        openssl_sign($order->id . '9001' . $status . $desc, $sig, $key, OPENSSL_ALGO_SHA256);

        return ['type' => 'ONE_TIME', 'orderId' => (string) $order->id, 'trnId' => 9001, 'status' => $status, 'desc' => $desc, 'signature' => base64_encode($sig)];
    };

    // Unsigned / forged (signed by the merchant key, not DirectPay's): ignored.
    expect($service->handleDirectPayNotify($store, ['orderId' => (string) $order->id, 'trnId' => 9001, 'status' => 'SUCCESS', 'desc' => 'Approved']))->toBeFalse()
        ->and($service->handleDirectPayNotify($store, $post($merchantPrivate, 'SUCCESS', 'Approved')))->toBeFalse()
        ->and($order->fresh()->payment_status)->toBe('unpaid');

    expect($service->handleDirectPayNotify($store, $post($directPayPrivate, 'FAILED', 'Do not honour')))->toBeTrue()
        ->and($order->fresh()->payment_status)->toBe('unpaid')
        ->and($order->fresh()->internal_note)->toContain('Do not honour');

    expect($service->handleDirectPayNotify($store, $post($directPayPrivate, 'SUCCESS', 'Approved')))->toBeTrue()
        ->and($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->payment_reference)->toBe('9001');
});

it('creates a Genie transaction in cents with the client library signature', function () {
    Http::fake(['https://api.uat.geniebiz.lk/public/transactions' => Http::response(['id' => 'G-77', 'url' => 'https://pay.geniebiz.lk/G-77', 'state' => 'INITIATED'], 201)]);
    $g     = gwRow('genie', ['api_key' => 'GKEY']);
    $order = gwOrder('genie', 1234.5);

    expect((new GenieGateway)->start($g, gwStore(), $order, 'LKR', 'https://shop.test/return'))->toBe(['redirect_url' => 'https://pay.geniebiz.lk/G-77'])
        ->and($order->fresh()->payment_reference)->toBe('G-77');

    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'GKEY') && $r['amount'] === 123450 && $r['localId'] === (string) $order->id
        && $r['signature'] === sha1('amount=123450&currency=LKR&apiKey=GKEY')
        && str_contains($r['webhook'], '/api/shop/abc-solution/genie/notify'));
});

it('marks a Genie order paid only when Genie reports a confirmed payment for that order', function () {
    $store = gwServiceStore();
    gwRow('genie', ['api_key' => 'GKEY'])->save();
    $order = gwOrder('genie', 1500);
    Http::fake([
        '*/transactions/T-OTHER' => Http::response(['id' => 'T-OTHER', 'localId' => '999', 'state' => 'CONFIRMED', 'amount' => 150000, 'currency' => 'LKR']),
        '*/transactions/T-QR'    => Http::response(['id' => 'T-QR', 'localId' => (string) $order->id, 'state' => 'QR_CODE_GENERATED']),
        '*/transactions/T-SHORT' => Http::response(['id' => 'T-SHORT', 'localId' => (string) $order->id, 'state' => 'CONFIRMED', 'amount' => 100, 'currency' => 'LKR']),
        '*/transactions/T-OK'    => Http::response(['id' => 'T-OK', 'localId' => (string) $order->id, 'state' => 'CONFIRMED', 'amount' => 150000, 'currency' => 'LKR']),
    ]);
    $service = app(\Modules\Ecommerce\Services\PaymentGatewayService::class);

    foreach (['T-OTHER', 'T-QR', 'T-SHORT'] as $txn) {
        $service->handleGenieNotify($store, ['localId' => $order->id, 'transactionId' => $txn]);
        expect($order->fresh()->payment_status)->toBe('unpaid');
    }

    $service->confirmReturn($store, $order->fresh(), ['transactionId' => 'T-OK']);
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->payment_reference)->toBe('T-OK');
});

it('only accepts Payments.lk secret keys', function () {
    expect(PaymentsLkGateway::keyProblem('sk_test_abc'))->toBeNull()
        ->and(PaymentsLkGateway::keyProblem('sk_live_abc'))->toBeNull()
        ->and(PaymentsLkGateway::keyProblem('pk_test_abc'))->toContain('not the publishable')
        ->and(PaymentsLkGateway::keyProblem('hello'))->toContain('sk_test_');
});

it('creates a Payments.lk checkout in cents with an idempotency key', function () {
    Http::fake(['https://api.payments.lk/v1/checkouts' => Http::response(['object' => 'checkout', 'id' => 'chk_123', 'status' => 'open', 'url' => 'https://payments.lk/checkout/chk_123'], 201)]);
    $g     = gwRow('paymentslk', ['secret_key' => 'sk_test_abc']);
    $order = gwOrder('paymentslk', 3500);

    expect((new PaymentsLkGateway)->start($g, gwStore(), $order, 'LKR', 'https://shop.test/return'))->toBe(['redirect_url' => 'https://payments.lk/checkout/chk_123'])
        ->and($order->fresh()->payment_reference)->toBe('chk_123');

    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer sk_test_abc') && $r->hasHeader('Idempotency-Key')
        && $r['amountCents'] === 350000 && $r['currency'] === 'LKR' && $r['reference'] === 'WEB-000001'
        && $r['customer']['email'] === 'nimal@example.com' && $r['successUrl'] === 'https://shop.test/return');
});

it('marks a Payments.lk order paid only when its own checkout succeeded in full', function () {
    $store = gwServiceStore();
    gwRow('paymentslk', ['secret_key' => 'sk_test_abc'])->save();
    $order = gwOrder('paymentslk', 3500);
    $order->update(['payment_reference' => 'chk_123']);
    Http::fake(['https://api.payments.lk/v1/checkouts/chk_123' => Http::sequence()
        ->push(['id' => 'chk_123', 'payment' => ['id' => 'pay_1', 'status' => 'processing', 'amountCents' => 350000, 'currency' => 'LKR']])
        ->push(['id' => 'chk_123', 'payment' => ['id' => 'pay_1', 'status' => 'succeeded', 'amountCents' => 100, 'currency' => 'LKR']])
        ->push(['id' => 'chk_123', 'payment' => ['id' => 'pay_1', 'status' => 'succeeded', 'amountCents' => 350000, 'currency' => 'LKR']])]);
    $service = app(\Modules\Ecommerce\Services\PaymentGatewayService::class);
    $hook    = ['type' => 'payment.succeeded', 'data' => ['object' => ['checkout' => 'chk_123', 'status' => 'succeeded']]];

    // A webhook for some other checkout does nothing (and makes no API call).
    expect($service->handlePaymentsLkNotify($store, ['data' => ['checkout' => 'chk_other']]))->toBeFalse();

    $service->handlePaymentsLkNotify($store, $hook);            // still processing
    $service->handlePaymentsLkNotify($store, $hook);            // short amount
    expect($order->fresh()->payment_status)->toBe('unpaid');

    $service->confirmReturn($store, $order->fresh(), ['checkout' => 'chk_123', 'status' => 'succeeded']);
    expect($order->fresh()->payment_status)->toBe('paid')
        ->and($order->fresh()->payment_reference)->toBe('pay_1');
});

it('signs the Cybersource form and accepts only correctly signed results for the order', function () {
    $g     = gwRow('hnb', ['profile_id' => 'PROF', 'access_key' => 'AK', 'secret_key' => 'shh']);
    $order = gwOrder('hnb');
    $form  = (new CybersourceGateway)->start($g, gwStore(), $order, 'LKR')['form'];
    $f     = $form['fields'];

    expect($form['action'])->toBe('https://testsecureacceptance.cybersource.com/pay')
        ->and(CybersourceGateway::verify($f, 'shh'))->toBeTrue()
        ->and(explode(',', $f['signed_field_names']))->toContain('amount', 'currency', 'reference_number', 'override_custom_receipt_page', 'signed_field_names')
        ->and($f['amount'])->toBe('1500.00')
        ->and($f['override_custom_receipt_page'])->toContain('/shop/abc-solution/cybersource/hnb/return');

    $order->refresh();
    $result = ['decision' => 'ACCEPT', 'req_reference_number' => 'WEB-000001', 'req_amount' => '1500.00', 'req_currency' => 'LKR',
        'req_transaction_uuid' => $f['transaction_uuid'], 'transaction_id' => 'TX-1'];
    $result['signed_field_names'] = implode(',', [...array_keys($result), 'signed_field_names']);
    $result['signature'] = CybersourceGateway::sign($result, 'shh');

    expect((new CybersourceGateway)->result($g, gwStore(), $order, $result, $ref))->toBe('paid')
        ->and($ref)->toBe('TX-1');

    $tampered = ['req_amount' => '1.00'] + $result;
    expect((new CybersourceGateway)->result($g, gwStore(), $order, $tampered))->toBeNull();

    $declined = ['decision' => 'DECLINE'] + $result;
    $declined['signature'] = CybersourceGateway::sign($declined, 'shh');
    expect((new CybersourceGateway)->result($g, gwStore(), $order, $declined))->toBe('failed');
});
