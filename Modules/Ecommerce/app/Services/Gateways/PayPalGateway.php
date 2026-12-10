<?php

namespace Modules\Ecommerce\Services\Gateways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;

/**
 * PayPal Checkout (REST Orders v2). The customer approves on PayPal, comes back to the
 * order page with ?token={paypal order id}, and we capture server-side.
 */
class PayPalGateway
{
    /** Currencies PayPal accepts for payments. LKR is not one of them. */
    public const CURRENCIES = ['AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'TWD',
        'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD'];

    private const ZERO_DECIMAL = ['HUF', 'JPY', 'TWD'];

    public static function supportsCurrency(string $currency): bool
    {
        return in_array(strtoupper($currency), self::CURRENCIES, true);
    }

    public static function amount(float $total, string $currency): string
    {
        return in_array(strtoupper($currency), self::ZERO_DECIMAL, true)
            ? (string) (int) round($total)
            : number_format($total, 2, '.', '');
    }

    public function start(PaymentGateway $g, Store $store, Order $order, string $currency, string $returnUrl): array
    {
        if (! self::supportsCurrency($currency)) {
            throw ValidationException::withMessages(['payment_method' => "PayPal does not accept {$currency}. Please choose another payment method."]);
        }

        $res = $this->api($g)
            ->withHeaders(['PayPal-Request-Id' => 'ecom-order-' . $order->id])
            ->post('/v2/checkout/orders', [
                'intent'         => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $order->order_no,
                    'custom_id'    => (string) $order->id,
                    'description'  => mb_substr("{$store->name} order {$order->order_no}", 0, 127),
                    'amount'       => ['currency_code' => $currency, 'value' => self::amount((float) $order->total, $currency)],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'brand_name'          => mb_substr((string) $store->name, 0, 127),
                    'user_action'         => 'PAY_NOW',
                    'shipping_preference' => 'NO_SHIPPING',
                    'return_url'          => $returnUrl,
                    'cancel_url'          => $returnUrl . '?cancelled=1',
                ]]],
            ]);

        $links = collect($res->json('links') ?? []);
        $url   = $links->firstWhere('rel', 'payer-action')['href'] ?? $links->firstWhere('rel', 'approve')['href'] ?? null;
        if (! $res->successful() || ! $url) {
            report(new \RuntimeException('PayPal create order failed: ' . $res->status() . ' ' . mb_substr($res->body(), 0, 500)));

            throw ValidationException::withMessages(['payment_method' => 'PayPal is not available right now. Please choose another payment method.']);
        }

        $order->update(['payment_reference' => (string) $res->json('id')]);

        return ['redirect_url' => $url];
    }

    /**
     * Capture an approved PayPal order. Returns the capture id when the full amount
     * was captured, otherwise null. Safe to call again (already-captured orders are re-read).
     */
    public function capture(PaymentGateway $g, Store $store, Order $order, string $paypalOrderId): ?string
    {
        if ($paypalOrderId === '' || $paypalOrderId !== $order->payment_reference) {
            return null;
        }

        try {
            $api = $this->api($g);
            $res = (clone $api)->withHeaders(['PayPal-Request-Id' => 'ecom-capture-' . $order->id])
                ->withBody('{}', 'application/json')
                ->post('/v2/checkout/orders/' . rawurlencode($paypalOrderId) . '/capture');
            $data = $res->successful() ? $res->json() : $api->get('/v2/checkout/orders/' . rawurlencode($paypalOrderId))->json();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $currency = strtoupper((string) $store->currency);
        $unit     = $data['purchase_units'][0] ?? [];
        $capture  = collect($unit['payments']['captures'] ?? [])->firstWhere('status', 'COMPLETED');

        if (($data['status'] ?? null) !== 'COMPLETED' || ! $capture
            || (string) ($unit['custom_id'] ?? $capture['custom_id'] ?? '') !== (string) $order->id
            || strtoupper((string) ($capture['amount']['currency_code'] ?? '')) !== $currency
            || abs((float) ($capture['amount']['value'] ?? 0) - (float) self::amount((float) $order->total, $currency)) > 0.009) {
            return null;
        }

        return (string) $capture['id'];
    }

    private function api(PaymentGateway $g): PendingRequest
    {
        $base = $g->is_sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';

        $token = Http::asForm()->acceptJson()->timeout(20)
            ->withBasicAuth((string) $g->credential('client_id'), (string) $g->credential('client_secret'))
            ->post($base . '/v1/oauth2/token', ['grant_type' => 'client_credentials']);

        if (! $token->successful() || ! $token->json('access_token')) {
            report(new \RuntimeException('PayPal auth failed: ' . $token->status()));

            throw ValidationException::withMessages(['payment_method' => 'PayPal is not available right now. Please choose another payment method.']);
        }

        return Http::baseUrl($base)->acceptJson()->asJson()->timeout(30)->withToken((string) $token->json('access_token'));
    }
}
