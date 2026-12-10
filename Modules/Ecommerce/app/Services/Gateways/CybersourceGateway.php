<?php

namespace Modules\Ecommerce\Services\Gateways;

use Illuminate\Support\Str;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;

/**
 * Visa Cybersource Secure Acceptance Hosted Checkout - used by HNB, Sampath Bank and
 * Commercial Bank. The browser POSTs a signed form to Cybersource; the result is POSTed
 * back (browser receipt + server back-office post) signed with the same HMAC key.
 */
class CybersourceGateway
{
    private const LIVE = 'https://secureacceptance.cybersource.com/pay';
    private const TEST = 'https://testsecureacceptance.cybersource.com/pay';

    public function start(PaymentGateway $g, Store $store, Order $order, string $currency): array
    {
        $names    = preg_split('/\s+/', trim($order->customer_name), 2);
        $callback = route('api.ecommerce.cybersource.return', ['slug' => $store->slug, 'gateway' => $g->gateway]);
        $uuid     = (string) Str::uuid();

        $fields = [
            'access_key'                   => (string) $g->credential('access_key'),
            'profile_id'                   => (string) $g->credential('profile_id'),
            'transaction_uuid'             => $uuid,
            'signed_date_time'             => gmdate('Y-m-d\TH:i:s\Z'),
            'locale'                       => 'en',
            'transaction_type'             => 'sale',
            'reference_number'             => $order->order_no,
            'amount'                       => number_format((float) $order->total, 2, '.', ''),
            'currency'                     => $currency,
            'override_custom_receipt_page' => $callback,
            'override_custom_cancel_page'  => $callback,
            'override_backoffice_post_url' => $callback,
            'bill_to_forename'             => self::clean($names[0] ?? $order->customer_name, 60),
            'bill_to_surname'              => self::clean(($names[1] ?? '') ?: ($names[0] ?? '-'), 60),
            'bill_to_email'                => $order->customer_email ?: ($store->contact_email ?: 'customer@example.com'),
            'bill_to_address_line1'        => self::clean($order->shipping_address, 60),
            'bill_to_address_city'         => self::clean($order->shipping_city ?: '-', 50),
            'bill_to_address_country'      => 'LK',
        ];
        $fields['signed_field_names']   = implode(',', [...array_keys($fields), 'signed_field_names', 'unsigned_field_names']);
        $fields['unsigned_field_names'] = '';
        $fields['signature']            = self::sign($fields, (string) $g->credential('secret_key'));

        $order->update(['payment_reference' => $uuid]);

        return ['form' => ['action' => $g->is_sandbox ? self::TEST : self::LIVE, 'fields' => $fields]];
    }

    /** HMAC-SHA256 over "name=value" pairs of the signed fields, comma-joined, base64. */
    public static function sign(array $fields, string $secret): string
    {
        $pairs = array_map(fn ($k) => $k . '=' . ($fields[$k] ?? ''), explode(',', (string) ($fields['signed_field_names'] ?? '')));

        return base64_encode(hash_hmac('sha256', implode(',', $pairs), $secret, true));
    }

    public static function verify(array $data, string $secret): bool
    {
        return ! empty($data['signed_field_names']) && ! empty($data['signature'])
            && hash_equals(self::sign($data, $secret), (string) $data['signature']);
    }

    /**
     * Check a signed result for this order. Returns 'paid' (with $reference set),
     * 'failed', or null when the post does not belong to this order.
     */
    public function result(PaymentGateway $g, Store $store, Order $order, array $data, ?string &$reference = null): ?string
    {
        if (! self::verify($data, (string) $g->credential('secret_key'))
            || (string) ($data['req_transaction_uuid'] ?? '') !== (string) $order->payment_reference) {
            return null;
        }

        $decision = strtoupper((string) ($data['decision'] ?? ''));
        if ($decision !== 'ACCEPT') {
            return 'failed';
        }

        if (abs((float) ($data['req_amount'] ?? 0) - (float) $order->total) > 0.009
            || strtoupper((string) ($data['req_currency'] ?? '')) !== strtoupper((string) $store->currency)) {
            return null;
        }

        $reference = (string) ($data['transaction_id'] ?? $order->order_no);

        return 'paid';
    }

    /** Cybersource rejects some punctuation in billing fields; keep it plain and short. */
    private static function clean(?string $v, int $max): string
    {
        $v = trim(preg_replace('/[^\p{L}\p{N} .,\-\/#\']+/u', ' ', (string) $v));

        return mb_substr(preg_replace('/\s+/', ' ', $v) ?: '-', 0, $max);
    }
}
