<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentGateway extends Model
{
    /**
     * Supported online gateways. `public` credential fields may be shown back to the
     * desktop client; `secret` fields are write-only (never returned by the API).
     *
     * `driver` picks the checkout protocol: several banks share one processor
     * (Mastercard Gateway "mpgs" or Visa "cybersource"), so they share a driver and
     * differ only in name, help text and gateway host.
     * `group` sorts cards in the desktop screen; `sandbox` = false hides the test-mode
     * switch where the bank instead issues separate test credentials.
     */
    public const CATALOG = [
        'stripe' => [
            'driver'      => 'stripe',
            'group'       => 'global',
            'name'        => 'Stripe',
            'description' => 'Visa, Mastercard, Amex, Apple Pay & Google Pay - worldwide.',
            'icon'        => 'fa-brands fa-stripe-s',
            'public'      => ['publishable_key'],
            'secret'      => ['secret_key'],
            'labels'      => ['publishable_key' => 'Publishable key (pk_…)', 'secret_key' => 'Secret key (sk_…)'],
            'help'        => ['text' => 'Find your keys in Stripe Dashboard → Developers → API keys.', 'url' => 'https://dashboard.stripe.com/apikeys'],
        ],
        'paypal' => [
            'driver'      => 'paypal',
            'group'       => 'global',
            'name'        => 'PayPal',
            'description' => 'PayPal balance, cards and Pay Later - worldwide. Needs a USD, EUR, GBP or other PayPal currency (not LKR).',
            'icon'        => 'fa-brands fa-paypal',
            'public'      => ['client_id'],
            'secret'      => ['client_secret'],
            'labels'      => ['client_id' => 'Client ID', 'client_secret' => 'Secret'],
            'help'        => ['text' => 'Create a REST app in PayPal Developer → Apps & Credentials, then copy its Client ID and Secret.', 'url' => 'https://developer.paypal.com/dashboard/applications'],
        ],
        'payhere' => [
            'driver'      => 'payhere',
            'group'       => 'local',
            'name'        => 'PayHere',
            'description' => 'Sri Lankan cards, eZ Cash, mCash, Genie & bank transfers (LKR / USD).',
            'icon'        => 'fa fa-credit-card',
            'public'      => ['merchant_id'],
            'secret'      => ['merchant_secret'],
            'labels'      => ['merchant_id' => 'Merchant ID', 'merchant_secret' => 'Merchant secret'],
            'help'        => ['text' => 'Merchant ID & secret: PayHere → Settings → Domains & Credentials (add your store domain).', 'url' => 'https://www.payhere.lk/merchant/'],
        ],
        'onepay' => [
            'driver'      => 'onepay',
            'group'       => 'local',
            'name'        => 'OnePay',
            'description' => 'Sri Lankan cards, LANKAQR and wallets - settled in LKR.',
            'icon'        => 'fa fa-wallet',
            'sandbox'     => false, // the sandbox app has its own credentials
            'public'      => ['app_id'],
            'secret'      => ['app_token', 'hash_salt'],
            'labels'      => ['app_id' => 'App ID', 'app_token' => 'App token', 'hash_salt' => 'Hash salt'],
            'notify'      => 'api.ecommerce.onepay.notify',
            'help'        => ['text' => 'OnePay merchant portal → Apps: copy the App ID, App token and Hash salt (use your sandbox app to test). Paste the callback URL below into the app.', 'url' => 'https://merchant.onepay.lk/'],
        ],
        'webxpay' => [
            'driver'       => 'webxpay',
            'group'        => 'local',
            'name'         => 'WEBXPAY',
            'description'  => 'Sri Lankan cards, eZ Cash, LANKAQR, bank EMI plans and more (LKR, USD, GBP, AUD).',
            'icon'         => 'fa fa-money-check',
            'public'       => ['public_key'],
            'secret'       => ['secret_key'],
            'multiline'    => ['public_key'],
            'labels'       => ['public_key' => 'Public key', 'secret_key' => 'Secret key'],
            'placeholders' => ['public_key' => "-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----"],
            'notify'       => 'api.ecommerce.webxpay.return',
            'notify_label' => 'Return URL',
            'help'         => ['text' => 'WEBXPAY dashboard → Settings → Integration: generate keys, then add the return URL below under Website Integration. Staging accounts are on stagingxpay.info.', 'url' => 'https://webxpay.com/'],
        ],
        'directpay' => [
            'driver'       => 'directpay',
            'group'        => 'local',
            'name'         => 'DirectPay',
            'description'  => 'Sri Lankan and international Visa, Mastercard & Amex cards (LKR / USD).',
            'icon'         => 'fa fa-credit-card',
            'public'       => ['merchant_id', 'public_key'],
            'secret'       => ['api_key', 'private_key'],
            'multiline'    => ['public_key', 'private_key'],
            'labels'       => ['merchant_id' => 'Merchant ID', 'api_key' => 'API key',
                'public_key' => 'DirectPay public key (verifies payment results)', 'private_key' => 'Your private key (signs payment requests)'],
            'placeholders' => ['public_key' => "-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----"],
            'help'         => ['text' => 'DirectPay portal → Settings → DirectPay Plugins: Merchant ID, API key and the key pair. Test with developer.directpay.lk credentials and sandbox on.', 'url' => 'https://portal.directpay.lk/'],
        ],
        'genie' => [
            'driver'      => 'genie',
            'group'       => 'local',
            'name'        => 'Genie Business',
            'description' => 'Dialog Genie, eZ Cash, Justpay wallets and Visa, Mastercard & Amex cards. Use your Genie account currency (usually LKR).',
            'icon'        => 'fa fa-mobile-screen',
            'public'      => [],
            'secret'      => ['api_key'],
            'labels'      => ['api_key' => 'API key'],
            'help'        => ['text' => 'Genie Business dashboard → Connect → Applications: copy the API key. Sandbox keys come from genie.integration@dialog.lk.', 'url' => 'https://dashboard.geniebiz.lk/connect/applications'],
        ],
        'paymentslk' => [
            'driver'       => 'paymentslk',
            'group'        => 'local',
            'name'         => 'Payments.lk',
            'description'  => 'PAYable\'s online gateway - Visa & Mastercard on Payable\'s rails. LKR, plus USD, GBP and EUR once enabled.',
            'icon'         => 'fa fa-bolt',
            'sandbox'      => false, // sk_test_ vs sk_live_ key decides the mode
            'public'       => [],
            'secret'       => ['secret_key'],
            'labels'       => ['secret_key' => 'Secret key (sk_test_… or sk_live_…)'],
            'notify'       => 'api.ecommerce.paymentslk.notify',
            'notify_label' => 'Webhook URL',
            'help'         => ['text' => 'Payments.lk dashboard → Developers: copy the secret key (sk_test_ to test, sk_live_ when approved) and add the webhook URL below.', 'url' => 'https://payments.lk/developers'],
        ],
        'combank' => self::MPGS + [
            'name'         => 'Commercial Bank',
            'description'  => 'Commercial Bank IPG on the Mastercard Payment Gateway - Visa, Mastercard & Amex cards.',
            'placeholders' => ['gateway_url' => 'https://cbcmpgs.gateway.mastercard.com'],
            'help'         => ['text' => 'Your merchant ID, API password and gateway URL come from Commercial Bank\'s card centre when your IPG is approved.', 'url' => 'https://www.combank.lk/'],
        ],
        'combank_cs' => self::CYBERSOURCE + [
            'name'        => 'Commercial Bank (Cybersource)',
            'description' => 'Commercial Bank IPG on Visa Cybersource - use this if the bank gave you a Cybersource profile.',
            'help'        => ['text' => 'Cybersource Business Center → Payment Configuration → Secure Acceptance Settings → your profile → Security.', 'url' => 'https://businesscenter.cybersource.com/'],
        ],
        'sampath' => self::CYBERSOURCE + [
            'name'        => 'Sampath Bank',
            'description' => 'Sampath Bank IPG on Visa Cybersource - Visa, Mastercard & Amex cards.',
            'help'        => ['text' => 'Sampath Bank issues your Cybersource profile. Keys: Business Center → Secure Acceptance Settings → your profile → Security.', 'url' => 'https://businesscenter.cybersource.com/'],
        ],
        'hnb' => self::CYBERSOURCE + [
            'name'        => 'HNB',
            'description' => 'Hatton National Bank IPG on Visa Cybersource - Visa, Mastercard & Amex cards.',
            'help'        => ['text' => 'HNB issues your Cybersource profile. Keys: Business Center → Secure Acceptance Settings → your profile → Security.', 'url' => 'https://businesscenter.cybersource.com/'],
        ],
        'seylan' => self::MPGS + [
            'name'         => 'Seylan Bank',
            'description'  => 'Seylan Bank IPG on the Mastercard Payment Gateway - Visa & Mastercard cards.',
            'placeholders' => ['gateway_url' => 'https://<bank>.gateway.mastercard.com'],
            'help'         => ['text' => 'Ask Seylan Bank merchant services for your merchant ID, API password and gateway URL.', 'url' => 'https://www.seylan.lk/'],
        ],
        'dfcc' => self::MPGS + [
            'name'         => 'DFCC Bank',
            'description'  => 'DFCC Internet Payment Gateway on the Mastercard Payment Gateway - for websites and apps.',
            'placeholders' => ['gateway_url' => 'https://<bank>.gateway.mastercard.com'],
            'help'         => ['text' => 'Ask DFCC Bank merchant services for your merchant ID, API password and gateway URL.', 'url' => 'https://www.dfcc.lk/'],
        ],
    ];

    /** Shared shape of a Mastercard Gateway (MPGS) bank. The bank issues separate TEST credentials, so no sandbox switch. */
    private const MPGS = [
        'driver'  => 'mpgs',
        'group'   => 'bank',
        'icon'    => 'fa fa-building-columns',
        'sandbox' => false,
        'public'  => ['gateway_url', 'merchant_id'],
        'secret'  => ['api_password'],
        'labels'  => ['gateway_url' => 'Gateway URL (from your bank)', 'merchant_id' => 'Merchant ID', 'api_password' => 'API password'],
    ];

    /** Shared shape of a Visa Cybersource Secure Acceptance bank. */
    private const CYBERSOURCE = [
        'driver' => 'cybersource',
        'group'  => 'bank',
        'icon'   => 'fa fa-building-columns',
        'public' => ['profile_id', 'access_key'],
        'secret' => ['secret_key'],
        'labels' => ['profile_id' => 'Profile ID', 'access_key' => 'Access key', 'secret_key' => 'Secret key'],
    ];

    public static function driverOf(string $gateway): ?string
    {
        return self::CATALOG[$gateway]['driver'] ?? null;
    }

    protected $table = 'ecom_payment_gateways';

    protected $fillable = ['business_id', 'gateway', 'is_enabled', 'is_sandbox', 'credentials'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'is_enabled'  => 'boolean',
            'is_sandbox'  => 'boolean',
            'credentials' => 'encrypted:array',
        ];
    }

    public function credential(string $key): ?string
    {
        $v = ($this->credentials ?? [])[$key] ?? null;

        return $v === null || $v === '' ? null : (string) $v;
    }

    /** All required credential fields are filled in. */
    public function isConfigured(): bool
    {
        $meta = self::CATALOG[$this->gateway] ?? null;
        if (! $meta) {
            return false;
        }

        foreach (array_merge($meta['public'], $meta['secret']) as $field) {
            if ($this->credential($field) === null) {
                return false;
            }
        }

        return true;
    }

    public function isUsable(): bool
    {
        return $this->is_enabled && $this->isConfigured();
    }
}
