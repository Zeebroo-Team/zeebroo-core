<?php

namespace Modules\Ecommerce\Services\Gateways;

use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;

/**
 * DirectPay (directpay.lk) browser payment, one-time (doc.directpay.lk/browserPayment/oneTime.html).
 *
 * Request: browser form POST, signed RSA-SHA256 with the MERCHANT's private key over the
 * concatenated field values (doc order, no separators).
 * Result: DirectPay POSTs _responseUrl with {orderId, trnId, status, desc, signature}, signed with
 * DIRECTPAY's key; we verify it with the DirectPay public key the merchant downloads from the portal.
 * The browser return (_returnUrl ?orderId&trnId&status) is unsigned and is never trusted.
 *
 * Note: DirectPay's own WooCommerce plugin skips both signatures; do not copy it.
 */
class DirectPayGateway
{
    private const LIVE    = 'https://pay.directpay.lk/';
    private const SANDBOX = 'https://testpay.directpay.lk/';

    private const PLUGIN_NAME    = 'CUSTOM';
    private const PLUGIN_VERSION = '1.0';

    public const CURRENCIES = ['LKR', 'USD'];

    public static function supportsCurrency(string $currency): bool
    {
        return in_array(strtoupper($currency), self::CURRENCIES, true);
    }

    public function start(PaymentGateway $g, Store $store, Order $order, string $currency, string $returnUrl): array
    {
        if (! self::supportsCurrency($currency)) {
            throw ValidationException::withMessages(['payment_method' => "DirectPay does not accept {$currency}. Please choose another payment method."]);
        }

        $key = Pem::privateKey($g->credential('private_key'));
        if (! $key) {
            throw ValidationException::withMessages(['payment_method' => 'DirectPay is not set up correctly for this store. Please choose another payment method.']);
        }

        $names = preg_split('/\s+/', trim($order->customer_name), 2);
        $f = [
            '_mId'           => (string) $g->credential('merchant_id'),
            '_amount'        => number_format((float) $order->total, 2, '.', ''),
            '_currency'      => $currency,
            '_pluginName'    => self::PLUGIN_NAME,
            '_pluginVersion' => self::PLUGIN_VERSION,
            '_returnUrl'     => $returnUrl,
            '_cancelUrl'     => $returnUrl . '?cancelled=1',
            '_orderId'       => (string) $order->id,
            '_reference'     => $order->order_no,
            '_firstName'     => self::clean($names[0] ?? $order->customer_name),
            '_lastName'      => self::clean(($names[1] ?? '') ?: '-'),
            '_email'         => $order->customer_email ?: ($store->contact_email ?: 'customer@example.com'),
            '_description'   => self::clean("{$store->name} order {$order->order_no}"),
            'api_key'        => (string) $g->credential('api_key'),
            '_responseUrl'   => route('api.ecommerce.directpay.notify', ['slug' => $store->slug]),
        ];

        // Signed string = the values above, in exactly this order, joined with no separator.
        if (! openssl_sign(implode('', $f), $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw ValidationException::withMessages(['payment_method' => 'DirectPay is not set up correctly for this store. Please choose another payment method.']);
        }

        $f['_type']      = 'ONE_TIME';
        $f['_mobileNo']  = preg_replace('/\D+/', '', (string) $order->customer_phone);
        $f['signature']  = base64_encode($signature);

        return ['form' => ['action' => $g->is_sandbox ? self::SANDBOX : self::LIVE, 'fields' => $f]];
    }

    /**
     * Verify a _responseUrl post. Returns null when the signature does not check out,
     * otherwise ['order_id', 'transaction_id', 'status', 'desc'].
     */
    public function parse(PaymentGateway $g, array $data): ?array
    {
        $key = Pem::publicKey($g->credential('public_key'));
        $r   = [
            'order_id'       => (string) ($data['orderId'] ?? ''),
            'transaction_id' => (string) ($data['trnId'] ?? ''),
            'status'         => (string) ($data['status'] ?? ''),
            'desc'           => (string) ($data['desc'] ?? ''),
        ];
        $sig = base64_decode((string) ($data['signature'] ?? ''), true);

        if (! $key || ! $sig || $r['order_id'] === ''
            || openssl_verify($r['order_id'] . $r['transaction_id'] . $r['status'] . $r['desc'], $sig, $key, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }

        return $r;
    }

    /** Keep names and descriptions plain: they are part of the signed string. */
    private static function clean(string $v): string
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', $v)), 0, 60);
    }
}
