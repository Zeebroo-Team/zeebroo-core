<?php

namespace Modules\Ecommerce\Services\Gateways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;

/**
 * Payments.lk (PAYable's online gateway) hosted checkout - payments.lk/developers/api.
 *
 * Flow: POST /v1/checkouts (amountCents, Idempotency-Key) -> customer pays at `url` ->
 * return to successUrl (?checkout=chk_..&status=..) and a webhook. As the docs advise, neither
 * is trusted: we GET /v1/checkouts/{our stored id} and require payment.status = succeeded.
 * One host for test and live: the sk_test_ / sk_live_ key decides the mode.
 */
class PaymentsLkGateway
{
    private const BASE = 'https://api.payments.lk';

    /** LKR always; USD, GBP, EUR once enabled on the merchant's account. */
    public const CURRENCIES = ['LKR', 'USD', 'GBP', 'EUR'];

    public static function supportsCurrency(string $currency): bool
    {
        return in_array(strtoupper($currency), self::CURRENCIES, true);
    }

    /** Message when the pasted key is not a secret key, else null. */
    public static function keyProblem(?string $key): ?string
    {
        $key = (string) $key;
        if (str_starts_with($key, 'pk_') || str_starts_with($key, 'ak_')) {
            return 'Use the secret key (sk_test_... or sk_live_...), not the publishable or agent key.';
        }

        return preg_match('/^sk_(test|live)_\S+$/', $key) ? null : 'Payments.lk secret keys start with sk_test_ or sk_live_.';
    }

    public function start(PaymentGateway $g, Store $store, Order $order, string $currency, string $returnUrl): array
    {
        if (! self::supportsCurrency($currency)) {
            throw ValidationException::withMessages(['payment_method' => "Payments.lk does not accept {$currency}. Please choose another payment method."]);
        }

        $name = trim($order->customer_name);
        $res  = $this->api($g)
            ->withHeaders(['Idempotency-Key' => 'ecom-order-' . $order->id . '-' . $order->order_no])
            ->post('/v1/checkouts', array_filter([
                'amountCents' => (int) round((float) $order->total * 100),
                'currency'    => $currency,
                'description' => mb_substr("{$store->name} order {$order->order_no}", 0, 120),
                'reference'   => mb_substr($order->order_no, 0, 64),
                'customer'    => array_filter([
                    'name'  => mb_substr(mb_strlen($name) >= 2 ? $name : 'Customer', 0, 80),
                    'email' => $order->customer_email ?: ($store->contact_email ?: 'customer@example.com'),
                    'phone' => $order->customer_phone ?: null,
                ]),
                'successUrl'  => $returnUrl,
                'cancelUrl'   => $returnUrl . '?cancelled=1',
            ]));

        $id  = (string) $res->json('id');
        $url = (string) $res->json('url');
        if (! $res->successful() || $id === '' || $url === '') {
            report(new \RuntimeException('Payments.lk create checkout failed: ' . $res->status() . ' ' . mb_substr($res->body(), 0, 800)));

            throw ValidationException::withMessages(['payment_method' => 'Payments.lk is not available right now. Please choose another payment method.']);
        }

        $order->update(['payment_reference' => $id]);

        return ['redirect_url' => $url];
    }

    /** Payment id when the order's checkout was paid in full, otherwise null. */
    public function confirm(PaymentGateway $g, Store $store, Order $order): ?string
    {
        $id = (string) $order->payment_reference;
        if (! preg_match('/^chk_[A-Za-z0-9_]+$/', $id)) {
            return null;
        }

        try {
            $c = $this->api($g)->get('/v1/checkouts/' . rawurlencode($id))->json();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $p = $c['payment'] ?? null;
        if (! is_array($p) || ($c['id'] ?? null) !== $id
            || ($p['status'] ?? null) !== 'succeeded'
            || (int) ($p['amountCents'] ?? -1) !== (int) round((float) $order->total * 100)
            || strtoupper((string) ($p['currency'] ?? '')) !== strtoupper((string) $store->currency)) {
            return null;
        }

        return (string) ($p['id'] ?? $id);
    }

    /** Every checkout id (chk_...) anywhere in a webhook body - the body itself is never trusted. */
    public static function checkoutIds(array $payload): array
    {
        $ids = [];
        array_walk_recursive($payload, function ($v) use (&$ids) {
            if (is_string($v) && preg_match('/^chk_[A-Za-z0-9_]+$/', $v)) {
                $ids[] = $v;
            }
        });

        return array_values(array_unique($ids));
    }

    private function api(PaymentGateway $g): PendingRequest
    {
        return Http::baseUrl(self::BASE)->acceptJson()->asJson()->timeout(30)
            ->withToken((string) $g->credential('secret_key'));
    }
}
