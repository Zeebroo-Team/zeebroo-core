<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\Gateways\CybersourceGateway;
use Modules\Ecommerce\Services\Gateways\DirectPayGateway;
use Modules\Ecommerce\Services\Gateways\GenieGateway;
use Modules\Ecommerce\Services\Gateways\Pem;
use Modules\Ecommerce\Services\Gateways\MpgsGateway;
use Modules\Ecommerce\Services\Gateways\OnePayGateway;
use Modules\Ecommerce\Services\Gateways\PaymentsLkGateway;
use Modules\Ecommerce\Services\Gateways\PayPalGateway;
use Modules\Ecommerce\Services\Gateways\WebxpayGateway;
use Stripe\StripeClient;

/**
 * Online payment gateways for the storefront. Each business connects its OWN
 * merchant account (Stripe, PayPal, PayHere, bank IPGs) — money goes straight to the merchant.
 * Stripe and PayHere live here; the other protocols are drivers in Services\Gateways.
 */
class PaymentGatewayService
{
    private const PAYHERE_LIVE    = 'https://www.payhere.lk/pay/checkout';
    private const PAYHERE_SANDBOX = 'https://sandbox.payhere.lk/pay/checkout';

    public function __construct(
        private readonly PayPalGateway      $paypal,
        private readonly MpgsGateway        $mpgs,
        private readonly CybersourceGateway $cybersource,
        private readonly OnePayGateway      $onepay,
        private readonly WebxpayGateway     $webxpay,
        private readonly DirectPayGateway   $directpay,
        private readonly GenieGateway       $genie,
        private readonly PaymentsLkGateway  $paymentslk,
    ) {}

    /** Every catalog gateway for the business (unsaved defaults for ones never configured). */
    public function all(Business $business): Collection
    {
        $rows = PaymentGateway::where('business_id', $business->id)->get()->keyBy('gateway');

        return collect(array_keys(PaymentGateway::CATALOG))->map(fn ($key) => $rows[$key]
            ?? new PaymentGateway(['business_id' => $business->id, 'gateway' => $key, 'is_enabled' => false, 'is_sandbox' => true]));
    }

    public function find(Business $business, string $gateway): ?PaymentGateway
    {
        return PaymentGateway::where('business_id', $business->id)->where('gateway', $gateway)->first();
    }

    /** @return string[] online gateway keys the storefront may offer right now */
    public function usableKeys(Business|int $business): array
    {
        $id = $business instanceof Business ? $business->id : $business;

        return PaymentGateway::where('business_id', $id)->where('is_enabled', true)->get()
            ->filter->isUsable()->pluck('gateway')->values()->all();
    }

    /**
     * Save settings. Blank secret fields keep the stored value, so the desktop
     * client never needs to read secrets back.
     */
    public function update(Business $business, string $gateway, array $data): PaymentGateway
    {
        $meta = PaymentGateway::CATALOG[$gateway];
        $row  = PaymentGateway::firstOrNew(['business_id' => $business->id, 'gateway' => $gateway]);

        $creds = $row->credentials ?? [];
        foreach ($meta['public'] as $f) {
            if (array_key_exists($f, $data)) {
                $creds[$f] = trim((string) $data[$f]);
            }
        }
        if ($meta['driver'] === 'mpgs' && ($creds['gateway_url'] ?? '') !== '') {
            $host = MpgsGateway::host($creds['gateway_url']);
            if (! $host) {
                throw ValidationException::withMessages(['gateway_url' => 'Enter the gateway URL your bank gave you, e.g. https://yourbank.gateway.mastercard.com']);
            }
            $creds['gateway_url'] = $host;
        }
        if ($meta['driver'] === 'directpay') {
            if (($creds['public_key'] ?? '') !== '' && ! ($creds['public_key'] = Pem::publicKey($creds['public_key']))) {
                throw ValidationException::withMessages(['public_key' => 'That is not a valid DirectPay public key. Copy the whole key from the DirectPay portal.']);
            }
            if (! empty($data['private_key'])) {
                $pem = Pem::privateKey($data['private_key']);
                if (! $pem) {
                    throw ValidationException::withMessages(['private_key' => 'That is not a valid private key. Copy the whole private key file from the DirectPay portal.']);
                }
                $data['private_key'] = $pem;
            }
        }
        if ($meta['driver'] === 'paymentslk' && ! empty($data['secret_key']) && ($problem = PaymentsLkGateway::keyProblem(trim((string) $data['secret_key'])))) {
            throw ValidationException::withMessages(['secret_key' => $problem]);
        }
        if ($meta['driver'] === 'webxpay' && ($creds['public_key'] ?? '') !== '') {
            $pem = WebxpayGateway::normalizeKey($creds['public_key']);
            if (! $pem) {
                throw ValidationException::withMessages(['public_key' => 'That is not a valid WEBXPAY public key. Copy the whole key from your WEBXPAY dashboard.']);
            }
            $creds['public_key'] = $pem;
        }
        foreach ($meta['secret'] as $f) {
            if (! empty($data[$f])) {
                $creds[$f] = trim((string) $data[$f]);
            }
        }
        $row->credentials = $creds;

        if (array_key_exists('is_sandbox', $data)) {
            $row->is_sandbox = (bool) $data['is_sandbox'];
        }
        if (array_key_exists('is_enabled', $data)) {
            $row->is_enabled = (bool) $data['is_enabled'];
        }

        if ($row->is_enabled && ! $row->isConfigured()) {
            throw ValidationException::withMessages(['is_enabled' => "Enter all {$meta['name']} credentials before enabling it."]);
        }

        $this->assertKeyMode($row);
        $row->save();

        return $row;
    }

    /** Stripe test keys must be used in sandbox and live keys in live mode — catches the most common setup mistake. */
    private function assertKeyMode(PaymentGateway $row): void
    {
        if ($row->gateway !== 'stripe' || ! $row->isConfigured()) {
            return;
        }
        $pk = (string) $row->credential('publishable_key');
        $sk = (string) $row->credential('secret_key');
        if (! str_starts_with($pk, 'pk_') || ! (str_starts_with($sk, 'sk_') || str_starts_with($sk, 'rk_'))) {
            throw ValidationException::withMessages(['secret_key' => 'Stripe keys should start with pk_ (publishable) and sk_ (secret).']);
        }
        $testKeys = str_contains($sk, '_test_');
        if ($testKeys !== (bool) $row->is_sandbox) {
            throw ValidationException::withMessages(['is_sandbox' => $testKeys
                ? 'These are Stripe TEST keys - turn on sandbox mode, or paste your live keys.'
                : 'These are Stripe LIVE keys - turn off sandbox mode, or paste your test keys.']);
        }
    }

    /** Message explaining why $gateway cannot take payments in $currency, or null when it can. */
    public function currencyProblem(string $gateway, string $currency): ?string
    {
        if (PaymentGateway::driverOf($gateway) === 'paypal' && ! PayPalGateway::supportsCurrency($currency)) {
            return "PayPal does not accept {$currency}. Change the store currency to USD, EUR, GBP or another PayPal currency to use it.";
        }
        if (PaymentGateway::driverOf($gateway) === 'onepay' && ! OnePayGateway::supportsCurrency($currency)) {
            return "OnePay does not accept {$currency}. It takes LKR, USD, GBP, EUR, AUD, JPY, INR, CHF, CAD and SGD.";
        }
        if (PaymentGateway::driverOf($gateway) === 'webxpay' && ! WebxpayGateway::supportsCurrency($currency)) {
            return "WEBXPAY does not accept {$currency}. It takes LKR, USD, GBP and AUD.";
        }
        if (PaymentGateway::driverOf($gateway) === 'directpay' && ! DirectPayGateway::supportsCurrency($currency)) {
            return "DirectPay does not accept {$currency}. It takes LKR and USD.";
        }
        if (PaymentGateway::driverOf($gateway) === 'paymentslk' && ! PaymentsLkGateway::supportsCurrency($currency)) {
            return "Payments.lk does not accept {$currency}. It takes LKR, and USD, GBP or EUR once enabled on your account.";
        }

        return null;
    }

    /**
     * Begin an online payment for a freshly placed order. Returns either
     * `redirect_url` (Stripe, PayPal, MPGS pay page) or a `form` the browser auto-submits (PayHere, Cybersource).
     */
    public function start(Store $store, Order $order): array
    {
        $gateway = $this->find($store->business, $order->payment_method);
        if (! $gateway || ! $gateway->isUsable()) {
            throw ValidationException::withMessages(['payment_method' => 'That payment method is not available.']);
        }

        $currency = strtoupper((string) $store->currency);
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw ValidationException::withMessages(['payment_method' => 'Online payment is not set up correctly for this store (currency).']);
        }

        $returnUrl = route('ecommerce.storefront.order', ['slug' => $store->slug, 'token' => $order->access_token]);

        return match (PaymentGateway::driverOf($order->payment_method)) {
            'stripe'      => $this->startStripe($gateway, $store, $order, $currency, $returnUrl),
            'payhere'     => $this->startPayhere($gateway, $store, $order, $currency, $returnUrl),
            'paypal'      => $this->paypal->start($gateway, $store, $order, $currency, $returnUrl),
            'mpgs'        => $this->mpgs->start($gateway, $store, $order, $currency, $returnUrl),
            'cybersource' => $this->cybersource->start($gateway, $store, $order, $currency),
            'onepay'      => $this->onepay->start($gateway, $store, $order, $currency, $returnUrl),
            'webxpay'     => $this->webxpay->start($gateway, $store, $order, $currency),
            'directpay'   => $this->directpay->start($gateway, $store, $order, $currency, $returnUrl),
            'genie'       => $this->genie->start($gateway, $store, $order, $currency, $returnUrl),
            'paymentslk'  => $this->paymentslk->start($gateway, $store, $order, $currency, $returnUrl),
        };
    }

    /**
     * Payments.lk webhook. Only a pointer: the order is found by its stored checkout id
     * and confirmed with GET /v1/checkouts/{id}, so a forged body can do nothing.
     */
    public function handlePaymentsLkNotify(Store $store, array $data): bool
    {
        $ids = PaymentsLkGateway::checkoutIds($data);
        if (! $ids) {
            return false;
        }

        $order = Order::where('business_id', $store->business_id)
            ->whereIn('payment_reference', $ids)
            ->whereIn('payment_method', array_keys(array_filter(PaymentGateway::CATALOG, fn ($m) => $m['driver'] === 'paymentslk')))
            ->first();
        if (! $order) {
            return false;
        }

        $this->confirmPaymentsLk($store, $order);

        return true;
    }

    private function confirmPaymentsLk(Store $store, Order $order): void
    {
        $g = $this->find($store->business, $order->payment_method);
        if ($order->payment_status !== 'paid' && $g?->isConfigured() && ($ref = $this->paymentslk->confirm($g, $store, $order))) {
            $this->markPaid($order, $ref);
        }
    }

    /**
     * Genie webhook ({transactionId, localId, signature}). Only a pointer: the transaction is
     * fetched from Genie and must name this order (localId) and be paid in full.
     */
    public function handleGenieNotify(Store $store, array $data): bool
    {
        $order = Order::where('business_id', $store->business_id)
            ->whereKey((int) ($data['localId'] ?? 0))
            ->whereIn('payment_method', array_keys(array_filter(PaymentGateway::CATALOG, fn ($m) => $m['driver'] === 'genie')))
            ->first();
        if (! $order) {
            return false;
        }

        $this->confirmGenie($store, $order, (string) ($data['transactionId'] ?? ''));

        return true;
    }

    private function confirmGenie(Store $store, Order $order, ?string $transactionId): void
    {
        $g = $this->find($store->business, $order->payment_method);
        if ($order->payment_status !== 'paid' && $g?->isConfigured() && ($ref = $this->genie->confirm($g, $store, $order, $transactionId ?: null))) {
            $this->markPaid($order, $ref);
        }
    }

    /**
     * DirectPay _responseUrl post (server to server, RSA-signed by DirectPay).
     * The amount is not in the result, but it was inside our signed request, so it cannot have been altered.
     */
    public function handleDirectPayNotify(Store $store, array $data): bool
    {
        foreach (array_keys(array_filter(PaymentGateway::CATALOG, fn ($m) => $m['driver'] === 'directpay')) as $key) {
            $g = $this->find($store->business, $key);
            if (! $g?->isConfigured() || ! ($r = $this->directpay->parse($g, $data))) {
                continue;
            }

            $order = Order::where('business_id', $store->business_id)->where('payment_method', $key)
                ->whereKey((int) $r['order_id'])->first();
            if (! $order) {
                return false;
            }

            if (strtoupper($r['status']) === 'SUCCESS') {
                $this->markPaid($order, $r['transaction_id'] ?: $order->order_no);
            } elseif ($order->payment_status !== 'paid') {
                $line = 'DirectPay payment ' . strtolower($r['status'] ?: 'failed') . ($r['desc'] !== '' ? " ({$r['desc']})" : '') . '.';
                if (! str_contains((string) $order->internal_note, $line)) {
                    $order->update(['internal_note' => trim(($order->internal_note ? $order->internal_note . "\n" : '') . $line)]);
                }
            }

            return true;
        }

        return false;
    }

    /**
     * WEBXPAY return POST (customer's browser, RSA-signed). Returns the order it belongs to,
     * or null when the signature or order does not check out.
     */
    public function handleWebxpayReturn(Store $store, array $post): ?Order
    {
        $keys = array_keys(array_filter(PaymentGateway::CATALOG, fn ($m) => $m['driver'] === 'webxpay'));
        foreach ($keys as $key) {
            $g = $this->find($store->business, $key);
            if (! $g?->isConfigured() || ! ($r = $this->webxpay->parse($g, $post))) {
                continue;
            }

            $order = Order::where('business_id', $store->business_id)->where('payment_method', $key)
                ->whereKey((int) $r['order_id'])->first();
            if (! $order) {
                return null;
            }

            $amountOk = $r['requested_amount'] === null || abs((float) $r['requested_amount'] - (float) $order->total) <= 0.009;
            if ($r['status'] === '0' && $amountOk) {
                $this->markPaid($order, $r['reference'] ?: $order->order_no);
            } elseif ($order->payment_status !== 'paid') {
                $line = 'WEBXPAY payment not completed' . ($r['comment'] !== '' ? " ({$r['comment']})" : '') . '.';
                if (! str_contains((string) $order->internal_note, $line)) {
                    $order->update(['internal_note' => trim(($order->internal_note ? $order->internal_note . "\n" : '') . $line)]);
                }
            }

            return $order;
        }

        return null;
    }

    /**
     * Customer is back on the order page from a redirect gateway: confirm the payment
     * with the gateway itself (the query string is only a hint, never trusted).
     */
    public function confirmReturn(Store $store, Order $order, array $query): void
    {
        if ($order->payment_status === 'paid') {
            return;
        }

        switch (PaymentGateway::driverOf($order->payment_method)) {
            case 'stripe':
                if (! empty($query['session_id'])) {
                    $this->confirmStripe($store, $order, (string) $query['session_id']);
                }
                break;
            case 'paypal':
                $g = $this->find($store->business, $order->payment_method);
                if (! empty($query['token']) && $g?->isConfigured() && ($ref = $this->paypal->capture($g, $store, $order, (string) $query['token']))) {
                    $this->markPaid($order, $ref);
                }
                break;
            case 'mpgs':
                $g = $this->find($store->business, $order->payment_method);
                if (! empty($query['resultIndicator']) && $g?->isConfigured() && ($ref = $this->mpgs->confirm($g, $store, $order))) {
                    $this->markPaid($order, $ref);
                }
                break;
            case 'genie':
                if (! empty($query['transactionId']) || $order->payment_reference) {
                    $this->confirmGenie($store, $order, (string) ($query['transactionId'] ?? ''));
                }
                break;
            case 'paymentslk':
                // Return adds ?checkout=chk_..; we always check our own stored id, never the query value.
                if (! empty($query['checkout']) || $order->placed_at?->gt(now()->subDay())) {
                    $this->confirmPaymentsLk($store, $order);
                }
                break;
            case 'onepay':
                // OnePay's return parameters are undocumented, so check status for recent orders on every visit
                // (the order page refreshes itself for a few minutes while it waits).
                if ($order->placed_at?->gt(now()->subDay())) {
                    $this->confirmOnePay($store, $order);
                }
                break;
        }
    }

    /**
     * OnePay server callback ({transaction_id, status, ...}, unsigned). Used only as a hint:
     * the order is looked up by its stored transaction id and confirmed with OnePay's status API.
     */
    public function handleOnePayNotify(Store $store, array $data): bool
    {
        $txn = (string) ($data['transaction_id'] ?? '');
        if ($txn === '') {
            return false;
        }

        $order = Order::where('business_id', $store->business_id)
            ->where('payment_reference', $txn)
            ->whereIn('payment_method', array_keys(array_filter(PaymentGateway::CATALOG, fn ($m) => $m['driver'] === 'onepay')))
            ->first();
        if (! $order) {
            return false;
        }

        $this->confirmOnePay($store, $order);

        return true;
    }

    private function confirmOnePay(Store $store, Order $order): void
    {
        $g = $this->find($store->business, $order->payment_method);
        if ($order->payment_status !== 'paid' && $g?->isConfigured() && ($ref = $this->onepay->confirm($g, $store, $order))) {
            $this->markPaid($order, $ref);
        }
    }

    /** Data for the MPGS /pay page, or null when the order has nothing to pay there. */
    public function mpgsPage(Store $store, Order $order): ?array
    {
        $g = $this->find($store->business, $order->payment_method);
        if (PaymentGateway::driverOf($order->payment_method) !== 'mpgs' || $order->payment_status === 'paid'
            || ! $order->payment_reference || ! $g?->isConfigured()) {
            return null;
        }

        return $this->mpgs->pageData($g, $order);
    }

    /**
     * Signed Cybersource result (browser receipt or back-office post).
     * Returns the order it belongs to, or null when the post is not valid.
     */
    public function handleCybersource(Store $store, string $gateway, array $data): ?Order
    {
        $g = PaymentGateway::driverOf($gateway) === 'cybersource' ? $this->find($store->business, $gateway) : null;
        if (! $g || ! $g->isConfigured()) {
            return null;
        }

        $order = Order::where('business_id', $store->business_id)
            ->where('order_no', (string) ($data['req_reference_number'] ?? ''))
            ->where('payment_method', $gateway)
            ->first();
        if (! $order) {
            return null;
        }

        $result = $this->cybersource->result($g, $store, $order, $data, $reference);
        if ($result === 'paid') {
            $this->markPaid($order, $reference);
        } elseif ($result === 'failed' && $order->payment_status !== 'paid') {
            $why  = match (strtoupper((string) ($data['decision'] ?? ''))) { 'CANCEL' => 'cancelled', 'DECLINE' => 'declined', default => 'failed' };
            $line = PaymentGateway::CATALOG[$gateway]['name'] . " card payment {$why}.";
            // The browser receipt and the back-office post both report it: note it once.
            if (! str_contains((string) $order->internal_note, $line)) {
                $order->update(['internal_note' => trim(($order->internal_note ? $order->internal_note . "\n" : '') . $line)]);
            }
        }

        return $result === null ? null : $order;
    }

    private function startStripe(PaymentGateway $g, Store $store, Order $order, string $currency, string $returnUrl): array
    {
        $session = (new StripeClient($g->credential('secret_key')))->checkout->sessions->create([
            'mode'                => 'payment',
            'customer_email'      => $order->customer_email ?: null,
            'client_reference_id' => (string) $order->id,
            'line_items'          => [[
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => strtolower($currency),
                    'unit_amount'  => (int) round((float) $order->total * 100),
                    'product_data' => ['name' => "{$store->name} - order {$order->order_no}"],
                ],
            ]],
            'success_url' => $returnUrl . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'  => $returnUrl . '?cancelled=1',
            'metadata'    => ['ecom_order_id' => (string) $order->id, 'order_no' => $order->order_no],
        ]);

        $order->update(['payment_reference' => $session->id]);

        return ['redirect_url' => $session->url];
    }

    private function startPayhere(PaymentGateway $g, Store $store, Order $order, string $currency, string $returnUrl): array
    {
        $merchantId = $g->credential('merchant_id');
        $amount     = number_format((float) $order->total, 2, '.', '');
        $names      = preg_split('/\s+/', trim($order->customer_name), 2);

        return ['form' => [
            'action' => $g->is_sandbox ? self::PAYHERE_SANDBOX : self::PAYHERE_LIVE,
            'fields' => [
                'merchant_id' => $merchantId,
                'return_url'  => $returnUrl,
                'cancel_url'  => $returnUrl . '?cancelled=1',
                'notify_url'  => route('api.ecommerce.payhere.notify', ['slug' => $store->slug]),
                'order_id'    => $order->order_no,
                'items'       => "{$store->name} order {$order->order_no}",
                'currency'    => $currency,
                'amount'      => $amount,
                'first_name'  => $names[0] ?? $order->customer_name,
                'last_name'   => $names[1] ?? '',
                'email'       => $order->customer_email ?: ($store->contact_email ?: 'customer@example.com'),
                'phone'       => $order->customer_phone,
                'address'     => $order->shipping_address,
                'city'        => $order->shipping_city ?: '-',
                'country'     => 'Sri Lanka',
                'hash'        => strtoupper(md5($merchantId . $order->order_no . $amount . $currency . strtoupper(md5($g->credential('merchant_secret'))))),
            ],
        ]];
    }

    /** Confirm a Stripe Checkout return by asking Stripe directly (never trust the query string). */
    public function confirmStripe(Store $store, Order $order, string $sessionId): bool
    {
        if ($order->payment_status === 'paid') {
            return true;
        }
        if ($order->payment_method !== 'stripe' || $sessionId !== $order->payment_reference) {
            return false;
        }
        $g = $this->find($store->business, 'stripe');
        if (! $g || ! $g->isConfigured()) {
            return false;
        }

        try {
            $session = (new StripeClient($g->credential('secret_key')))->checkout->sessions->retrieve($sessionId);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        if ($session->payment_status === 'paid' && (string) ($session->metadata['ecom_order_id'] ?? '') === (string) $order->id) {
            $this->markPaid($order, (string) ($session->payment_intent ?? $sessionId));

            return true;
        }

        return false;
    }

    /** PayHere server-to-server notification; verified with the md5sig. */
    public function handlePayhereNotify(Store $store, array $data): bool
    {
        $g = $this->find($store->business, 'payhere');
        if (! $g || ! $g->isConfigured()) {
            return false;
        }

        $merchantId = (string) ($data['merchant_id'] ?? '');
        $orderNo    = (string) ($data['order_id'] ?? '');
        $amount     = (string) ($data['payhere_amount'] ?? '');
        $currency   = (string) ($data['payhere_currency'] ?? '');
        $statusCode = (string) ($data['status_code'] ?? '');
        $expected   = strtoupper(md5($merchantId . $orderNo . $amount . $currency . $statusCode . strtoupper(md5($g->credential('merchant_secret')))));

        if ($merchantId !== $g->credential('merchant_id') || ! hash_equals($expected, strtoupper((string) ($data['md5sig'] ?? '')))) {
            return false;
        }

        $order = Order::where('business_id', $store->business_id)->where('order_no', $orderNo)->first();
        if (! $order || $order->payment_method !== 'payhere') {
            return false;
        }

        // Amount/currency must match what we asked for.
        if (abs((float) $amount - (float) $order->total) > 0.009 || strtoupper($currency) !== strtoupper((string) $store->currency)) {
            return false;
        }

        if ($statusCode === '2') {
            $this->markPaid($order, (string) ($data['payment_id'] ?? $orderNo));
        } elseif (in_array($statusCode, ['-1', '-2'], true) && $order->payment_status !== 'paid') {
            $order->update(['internal_note' => trim(($order->internal_note ? $order->internal_note . "\n" : '') . 'PayHere payment ' . ($statusCode === '-1' ? 'cancelled' : 'failed') . '.')]);
        }

        return true;
    }

    private function markPaid(Order $order, string $reference): void
    {
        $order->update([
            'payment_status'    => 'paid',
            'payment_reference' => $reference,
            'paid_at'           => now(),
            'status'            => $order->status === 'pending' ? 'confirmed' : $order->status,
        ]);
    }

    /** @param Store|null $store needed for gateways whose callback URL the merchant pastes into the gateway portal */
    public function format(PaymentGateway $g, ?Store $store = null): array
    {
        $meta = PaymentGateway::CATALOG[$g->gateway];
        $out  = [
            'notify_url'   => isset($meta['notify']) && $store?->slug ? route($meta['notify'], ['slug' => $store->slug]) : null,
            'notify_label' => $meta['notify_label'] ?? 'Callback URL',
            'key'         => $g->gateway,
            'driver'      => $meta['driver'],
            'group'       => $meta['group'],
            'name'        => $meta['name'],
            'description' => $meta['description'],
            'icon'        => $meta['icon'],
            'help'        => $meta['help'] ?? null,
            'has_sandbox' => $meta['sandbox'] ?? true,
            'is_enabled'  => (bool) $g->is_enabled,
            'is_sandbox'  => (bool) $g->is_sandbox,
            'configured'  => $g->isConfigured(),
            'fields'      => [],
        ];
        foreach ($meta['public'] as $f) {
            $out['fields'][] = ['key' => $f, 'label' => $meta['labels'][$f], 'secret' => false, 'value' => $g->credential($f),
                'placeholder' => $meta['placeholders'][$f] ?? null, 'multiline' => in_array($f, $meta['multiline'] ?? [], true)];
        }
        foreach ($meta['secret'] as $f) {
            $v = $g->credential($f);
            $multi = in_array($f, $meta['multiline'] ?? [], true);
            $out['fields'][] = ['key' => $f, 'label' => $meta['labels'][$f], 'secret' => true, 'is_set' => $v !== null, 'multiline' => $multi,
                // A PEM key ends in "-----", so its last characters say nothing: just say it is saved.
                'hint' => $v === null ? null : ($multi ? 'key' : '••••' . substr($v, -4))];
        }

        return $out;
    }
}
