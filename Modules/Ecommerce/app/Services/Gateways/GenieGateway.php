<?php

namespace Modules\Ecommerce\Services\Gateways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;

/**
 * Genie Business (geniebiz.lk) Connect API - cards, Genie, eZ Cash and other wallets.
 * Follows the official geniebiz/php-plugin client and the Genie WooCommerce plugin.
 *
 * Flow: POST /transactions (amount in cents, localId = our order id, redirectUrl, webhook)
 * -> customer pays at `url` -> return (?transactionId=...) and webhook ({transactionId, localId})
 * only tell us WHICH transaction to look at: we GET /transactions/{id} and trust its state.
 */
class GenieGateway
{
    private const LIVE    = 'https://api.geniebiz.lk/public/';
    private const SANDBOX = 'https://api.uat.geniebiz.lk/public/';

    /** States the official plugin treats as paid. */
    private const PAID_STATES = ['CONFIRMED', 'AUTHORIZED'];

    public static function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }

    /** sha1("amount={cents}&currency={cur}&apiKey={key}") - the client library's request signature. */
    public static function signature(int $cents, string $currency, string $apiKey): string
    {
        return sha1('amount=' . $cents . '&currency=' . $currency . '&apiKey=' . $apiKey);
    }

    public function start(PaymentGateway $g, Store $store, Order $order, string $currency, string $returnUrl): array
    {
        $cents = self::cents((float) $order->total);

        $res = $this->api($g)->post('transactions', [
            'amount'      => $cents,
            'currency'    => $currency,
            'localId'     => (string) $order->id,
            'redirectUrl' => $returnUrl,
            'webhook'     => route('api.ecommerce.genie.notify', ['slug' => $store->slug]),
            'apiVersion'  => '2.0',
            'appVersion'  => 'geniebiz-connect-php',
            'signMethod'  => 'sha1',
            'signature'   => self::signature($cents, $currency, (string) $g->credential('api_key')),
        ]);

        $url = $res->json('url');
        if (! $res->successful() || ! $url) {
            report(new \RuntimeException('Genie create transaction failed: ' . $res->status() . ' ' . mb_substr($res->body(), 0, 800)));

            throw ValidationException::withMessages(['payment_method' => 'Genie is not available right now. Please choose another payment method.']);
        }

        // The id may not be in the create response; the return and webhook carry it too.
        if ($id = $res->json('id')) {
            $order->update(['payment_reference' => (string) $id]);
        }

        return ['redirect_url' => (string) $url];
    }

    /**
     * Look the transaction up at Genie and return its id when it is a completed payment
     * for this order and amount, otherwise null.
     */
    public function confirm(PaymentGateway $g, Store $store, Order $order, ?string $transactionId = null): ?string
    {
        $id = $transactionId ?: $order->payment_reference;
        if (! $id || ! preg_match('/^[A-Za-z0-9_-]{1,100}$/', $id)) {
            return null;
        }

        try {
            $t = $this->api($g)->get('transactions/' . rawurlencode($id))->json();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if (! is_array($t) || (string) ($t['localId'] ?? '') !== (string) $order->id
            || ! in_array(strtoupper((string) ($t['state'] ?? '')), self::PAID_STATES, true)) {
            return null;
        }
        // Amount / currency are checked when Genie reports them.
        if (isset($t['amount']) && (int) $t['amount'] !== self::cents((float) $order->total)) {
            return null;
        }
        if (isset($t['currency']) && strtoupper((string) $t['currency']) !== strtoupper((string) $store->currency)) {
            return null;
        }

        return (string) ($t['id'] ?? $id);
    }

    private function api(PaymentGateway $g): PendingRequest
    {
        // Genie expects the raw API key in Authorization (no "Bearer").
        return Http::baseUrl($g->is_sandbox ? self::SANDBOX : self::LIVE)->acceptJson()->asJson()->timeout(30)
            ->withHeaders(['Authorization' => (string) $g->credential('api_key')]);
    }
}
