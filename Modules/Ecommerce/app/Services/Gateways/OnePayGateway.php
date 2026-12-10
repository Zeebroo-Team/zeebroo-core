<?php

namespace Modules\Ecommerce\Services\Gateways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;

/**
 * OnePay (onepay.lk) redirect checkout, API v3.
 *
 * Flow: create a checkout link server-side -> customer pays on OnePay -> OnePay returns
 * the customer to the order page and POSTs our callback URL. Neither the return nor the
 * callback is signed, so both only trigger a server-side Transaction Status check.
 * Sandbox vs live is decided by which app credentials the merchant pastes in.
 */
class OnePayGateway
{
    private const BASE = 'https://api.onepay.lk';

    /** Currencies OnePay lists (each must also be enabled on the merchant's app). Settlement is in LKR. */
    public const CURRENCIES = ['LKR', 'USD', 'GBP', 'EUR', 'AUD', 'JPY', 'INR', 'CHF', 'CAD', 'SGD'];

    public static function supportsCurrency(string $currency): bool
    {
        return in_array(strtoupper($currency), self::CURRENCIES, true);
    }

    /** sha256(app_id + currency + amount + hash_salt), lowercase hex - amount exactly as sent. */
    public static function hash(string $appId, string $currency, string $amount, string $salt): string
    {
        return hash('sha256', $appId . $currency . $amount . $salt);
    }

    /** Sri Lankan numbers to E.164 (+94...); anything else is passed through as digits with a +. */
    public static function phone(?string $raw): string
    {
        $d = preg_replace('/\D+/', '', (string) $raw);
        if (str_starts_with($d, '0') && strlen($d) === 10) {
            $d = '94' . substr($d, 1);
        } elseif (strlen($d) === 9) {
            $d = '94' . $d;
        }

        return '+' . $d;
    }

    public function start(PaymentGateway $g, Store $store, Order $order, string $currency, string $returnUrl): array
    {
        if (! self::supportsCurrency($currency)) {
            throw ValidationException::withMessages(['payment_method' => "OnePay does not accept {$currency}. Please choose another payment method."]);
        }

        $appId  = (string) $g->credential('app_id');
        $amount = number_format((float) $order->total, 2, '.', '');
        $names  = preg_split('/\s+/', trim($order->customer_name), 2);

        $res = $this->api($g)->post('/v3/checkout/link/', [
            'app_id'                   => $appId,
            'amount'                   => $amount,
            'currency'                 => $currency,
            'hash'                     => self::hash($appId, $currency, $amount, (string) $g->credential('hash_salt')),
            'reference'                => $order->order_no,
            'customer_first_name'      => $names[0] ?? $order->customer_name,
            'customer_last_name'       => ($names[1] ?? '') ?: '-',
            'customer_phone_number'    => self::phone($order->customer_phone),
            'customer_email'           => $order->customer_email ?: ($store->contact_email ?: 'customer@example.com'),
            'transaction_redirect_url' => $returnUrl,
            'additionalData'           => $order->order_no,
        ]);

        $url = $res->json('data.gateway.redirect_url') ?? $res->json('data.redirect_url') ?? $res->json('redirect_url');
        $txn = $res->json('data.ipg_transaction_id') ?? $res->json('ipg_transaction_id') ?? $res->json('data.gateway.ipg_transaction_id');

        // Without the transaction id the payment could never be confirmed, so refuse rather than take money blind.
        if (! $res->successful() || ! $url || ! $txn) {
            report(new \RuntimeException('OnePay create checkout failed: ' . $res->status() . ' ' . mb_substr($res->body(), 0, 800)));

            throw ValidationException::withMessages(['payment_method' => 'OnePay is not available right now. Please choose another payment method.']);
        }

        $order->update(['payment_reference' => (string) $txn]);

        return ['redirect_url' => (string) $url];
    }

    /** Ask OnePay whether the order's transaction was paid in full. Returns the reference to store, or null. */
    public function confirm(PaymentGateway $g, Store $store, Order $order): ?string
    {
        if (! $order->payment_reference) {
            return null;
        }

        try {
            $json = $this->api($g)->post('/v3/transaction/status/', [
                'app_id'                => (string) $g->credential('app_id'),
                'onepay_transaction_id' => (string) $order->payment_reference,
            ])->json();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        $d = is_array($json['data'] ?? null) ? $json['data'] : (array) $json;

        if (! in_array($d['status'] ?? null, [true, 1], true)
            || (string) ($d['ipg_transaction_id'] ?? $order->payment_reference) !== (string) $order->payment_reference
            || strtoupper((string) ($d['currency'] ?? '')) !== strtoupper((string) $store->currency)
            || abs((float) ($d['amount'] ?? 0) - (float) $order->total) > 0.009) {
            return null;
        }

        return (string) $order->payment_reference;
    }

    private function api(PaymentGateway $g): PendingRequest
    {
        // OnePay expects the raw app token in Authorization (no "Bearer").
        return Http::baseUrl(self::BASE)->acceptJson()->asJson()->timeout(30)
            ->withHeaders(['Authorization' => (string) $g->credential('app_token')]);
    }
}
