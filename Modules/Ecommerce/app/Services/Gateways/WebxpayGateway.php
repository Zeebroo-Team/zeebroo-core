<?php

namespace Modules\Ecommerce\Services\Gateways;

use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;

/**
 * WEBXPAY redirect integration (guide v3.0).
 *
 * Request: browser form POST; `payment` = base64(RSA-encrypt("order_id|amount", merchant public key)).
 * Response: WEBXPAY POSTs the customer's browser to the return URL set in the WEBXPAY dashboard with
 * `payment`, `signature`, `custom_fields`. The signature is RSA-decrypted with the same public key and
 * must equal the decoded payment. There is no server-to-server callback or status API.
 */
class WebxpayGateway
{
    private const LIVE    = 'https://webxpay.com/index.php?route=checkout/billing';
    private const STAGING = 'https://stagingxpay.info/index.php?route=checkout/billing';

    /** Sent by WEBXPAY's official PHP sample as the encryption "mechanism"; not otherwise documented. */
    private const ENC_METHOD = 'JCs3J+6oSz4V0LgE0zi/Bg==';

    public const CURRENCIES = ['LKR', 'USD', 'GBP', 'AUD'];

    public static function supportsCurrency(string $currency): bool
    {
        return in_array(strtoupper($currency), self::CURRENCIES, true);
    }

    /**
     * Turn a pasted key into PEM, or null when it is not a usable RSA public key.
     * Accepts a full PEM block or just the base64 body copied from the dashboard.
     */
    public static function normalizeKey(?string $raw): ?string
    {
        return Pem::publicKey($raw);
    }

    public function start(PaymentGateway $g, Store $store, Order $order, string $currency): array
    {
        if (! self::supportsCurrency($currency)) {
            throw ValidationException::withMessages(['payment_method' => "WEBXPAY does not accept {$currency}. Please choose another payment method."]);
        }

        $key = self::normalizeKey($g->credential('public_key'));
        // Our order id (numeric, unique) is the WEBXPAY order id; the return is matched back by it.
        $plain = $order->id . '|' . number_format((float) $order->total, 2, '.', '');
        if (! $key || ! openssl_public_encrypt($plain, $encrypted, $key)) {
            throw ValidationException::withMessages(['payment_method' => 'WEBXPAY is not set up correctly for this store. Please choose another payment method.']);
        }

        $names = preg_split('/\s+/', trim($order->customer_name), 2);
        $phone = preg_replace('/[^\d+]/', '', (string) $order->customer_phone);

        return ['form' => [
            'action' => $g->is_sandbox ? self::STAGING : self::LIVE,
            'fields' => [
                'first_name'       => mb_substr($names[0] ?? $order->customer_name, 0, 30),
                'last_name'        => mb_substr(($names[1] ?? '') ?: '-', 0, 30),
                'email'            => $order->customer_email ?: ($store->contact_email ?: 'customer@example.com'),
                'contact_number'   => mb_substr($phone, 0, 20),
                'address_line_one' => mb_substr((string) $order->shipping_address, 0, 100),
                'city'             => (string) $order->shipping_city,
                'country'          => 'Sri Lanka',
                'process_currency' => $currency,
                'cms'              => 'PHP',
                'custom_fields'    => base64_encode($order->order_no),
                'enc_method'       => self::ENC_METHOD,
                'secret_key'       => (string) $g->credential('secret_key'),
                'payment'          => base64_encode($encrypted),
            ],
        ]];
    }

    /**
     * Verify and parse a return POST. Returns null when the signature is not valid,
     * otherwise ['order_id', 'reference', 'status', 'requested_amount'].
     */
    public function parse(PaymentGateway $g, array $post): ?array
    {
        $key       = self::normalizeKey($g->credential('public_key'));
        $payment   = base64_decode((string) ($post['payment'] ?? ''), true);
        $signature = base64_decode((string) ($post['signature'] ?? ''), true);

        if (! $key || ! $payment || ! $signature
            || ! openssl_public_decrypt($signature, $signed, $key) || ! hash_equals((string) $signed, $payment)) {
            return null;
        }

        // The sample sends payment as plain "a|b|c"; the guide says it may also be RSA-encrypted.
        $plain = str_contains($payment, '|') ? $payment : (openssl_public_decrypt($payment, $dec, $key) ? (string) $dec : '');
        $f     = array_map('trim', explode('|', $plain));

        // Guide 2.6: order_id|order_refference_number|date_time_transaction|status_code|comment|payment_gateway_used|requested_amount|transacted_amount
        return [
            'order_id'         => $f[0] ?? '',
            'reference'        => $f[1] ?? '',
            'status'           => $f[3] ?? '',
            'comment'          => $f[4] ?? '',
            'requested_amount' => $f[6] ?? null,
        ];
    }
}
