<?php

namespace Modules\Ecommerce\Services\Gateways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;

/**
 * Mastercard Payment Gateway Services (MPGS) Hosted Checkout - used by Commercial Bank,
 * Seylan, DFCC and other banks, each on its own *.gateway.mastercard.com host.
 *
 * Flow: INITIATE_CHECKOUT creates a session server-side -> our /pay page opens the
 * bank's hosted payment page with checkout.js -> the gateway returns the customer to
 * the order page with ?resultIndicator=... -> we Retrieve Order to confirm the capture.
 */
class MpgsGateway
{
    public const API_VERSION = 100;

    /**
     * The bank's gateway host as https://host, or null when it is not a Mastercard gateway.
     * Restricting the host stops a stored URL from pointing our server at anything else.
     */
    public static function host(?string $url): ?string
    {
        $url  = trim((string) $url);
        $url  = preg_match('#^[a-z]+://#i', $url) ? $url : 'https://' . $url;
        $p    = parse_url($url);
        $host = strtolower($p['host'] ?? '');

        if (($p['scheme'] ?? '') !== 'https' || ! preg_match('/^([a-z0-9-]+\.)*mastercard\.com$/', $host)) {
            return null;
        }

        return 'https://' . $host;
    }

    public function start(PaymentGateway $g, Store $store, Order $order, string $currency, string $returnUrl): array
    {
        $res = $this->api($g)->post('/session', [
            'apiOperation' => 'INITIATE_CHECKOUT',
            'interaction'  => [
                'operation' => 'PURCHASE',
                'returnUrl' => $returnUrl,
                'cancelUrl' => $returnUrl . '?cancelled=1',
                'merchant'  => ['name' => mb_substr((string) $store->name, 0, 40)],
            ],
            'order' => [
                'id'          => $order->order_no,
                'amount'      => number_format((float) $order->total, 2, '.', ''),
                'currency'    => $currency,
                'description' => mb_substr("{$store->name} order {$order->order_no}", 0, 127),
            ],
        ]);

        $sessionId = (string) $res->json('session.id');
        if (! $res->successful() || $sessionId === '') {
            report(new \RuntimeException('MPGS initiate checkout failed (' . $g->gateway . '): ' . $res->status() . ' ' . mb_substr($res->body(), 0, 500)));

            throw ValidationException::withMessages(['payment_method' => 'Card payment is not available right now. Please choose another payment method.']);
        }

        $order->update(['payment_reference' => $sessionId]);

        return ['redirect_url' => route('ecommerce.storefront.pay', ['slug' => $store->slug, 'token' => $order->access_token])];
    }

    /** Data the /pay page needs to open the hosted payment page. */
    public function pageData(PaymentGateway $g, Order $order): array
    {
        return [
            'scriptUrl' => self::host($g->credential('gateway_url')) . '/static/checkout/checkout.min.js',
            'sessionId' => (string) $order->payment_reference,
        ];
    }

    /** Ask the gateway whether the order was paid in full. Returns a reference to store, or null. */
    public function confirm(PaymentGateway $g, Store $store, Order $order): ?string
    {
        try {
            $data = $this->api($g)->get('/order/' . rawurlencode($order->order_no))->json();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $captured = (float) ($data['totalCapturedAmount'] ?? 0);
        if (($data['status'] ?? null) !== 'CAPTURED'
            || strtoupper((string) ($data['currency'] ?? '')) !== strtoupper((string) $store->currency)
            || $captured + 0.009 < (float) $order->total) {
            return null;
        }

        $receipt = collect($data['transaction'] ?? [])->pluck('transaction.receipt')->filter()->last();

        return (string) ($receipt ?: $order->order_no);
    }

    private function api(PaymentGateway $g): PendingRequest
    {
        $host = self::host($g->credential('gateway_url'));
        if (! $host) {
            throw ValidationException::withMessages(['payment_method' => 'Card payment is not set up correctly for this store.']);
        }
        $merchant = (string) $g->credential('merchant_id');

        return Http::baseUrl("{$host}/api/rest/version/" . self::API_VERSION . '/merchant/' . rawurlencode($merchant))
            ->withBasicAuth('merchant.' . $merchant, (string) $g->credential('api_password'))
            ->acceptJson()->asJson()->timeout(30);
    }
}
