<?php

namespace Modules\Pos\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Account\Models\Account;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessPublicPage;
use Modules\Ecommerce\Models\Store as EcomStore;
use Modules\Purchase\Services\GrnPaymentSettlementService;

class PosSettingsService
{
    public function __construct(
        private readonly GrnPaymentSettlementService $grnPaymentSettlement,
    ) {
    }

    public const KEY_DEFAULT_DEPOSIT_ACCOUNT = 'pos.default_deposit_account_id';

    public const KEY_DISCOUNT_FIELD_ENABLED = 'pos.discount_field_enabled';

    /** @var string `inherit` | `light` | `dark` */
    public const KEY_DISPLAY_THEME = 'pos.display_theme';

    public const KEY_RECEIPT_HEADER = 'pos.receipt_header';

    public const KEY_RECEIPT_FOOTER = 'pos.receipt_footer';

    public const KEY_SHOW_BUSINESS_NAME = 'pos.show_business_name';

    public const KEY_SHOW_BUSINESS_ADDRESS = 'pos.show_business_address';

    /** @var string `58` | `80` — thermal receipt paper width in millimeters */
    public const KEY_RECEIPT_PAPER_WIDTH = 'pos.receipt_paper_width';

    public const KEY_CHECKOUT_MODAL_ENABLED = 'pos.checkout_modal_enabled';

    public const KEY_SHOW_ACCOUNT_INFO = 'pos.show_account_info';

    /** @var string `immediate` | `end_of_day` */
    public const KEY_PAYMENT_SETTLEMENT_MODE = 'pos.payment_settlement_mode';

    public const KEY_FEATURED_PRODUCTS_LIMIT = 'pos.featured_products_limit';

    public const KEY_FEATURED_CATEGORIES_LIMIT = 'pos.featured_categories_limit';

    public const KEY_SHOW_SERVICE_BOUND_PRODUCTS = 'pos.show_service_bound_products';

    public const KEY_DONT_SETTLE_TO_ACCOUNT = 'pos.dont_settle_to_account';

    // Off = sales are recorded without moving money into any account (most shops).
    // Never saved = on only when a default deposit account was already picked.
    public const KEY_USE_DEPOSIT_ACCOUNT = 'pos.use_deposit_account';

    /** @var string `fifo` | `choose` | `last_price` */
    public const KEY_STOCK_SELECTION_MODE = 'pos.stock_selection_mode';

    public const KEY_CHOOSE_PRICE = 'pos.choose_price';

    /** @var string `bill` | `invoice` */
    public const KEY_RECEIPT_MODE = 'pos.receipt_mode';

    public const KEY_RECEIPT_LOGO_URL = 'pos.receipt_logo_url';

    /** Printed receipt margins in mm (0–20 each), for printers that clip or offset the bill. */
    public const RECEIPT_MARGIN_SIDES = ['top', 'right', 'bottom', 'left'];

    public const RECEIPT_MARGIN_MAX_MM = 20;

    /** Gap in mm (0–20) between the receipt logo and the business name. */
    public const KEY_RECEIPT_LOGO_GAP = 'pos.receipt_logo_gap';

    public const RECEIPT_LOGO_GAP_DEFAULT_MM = 2;

    /** Receipt logo size as a percentage (50–300) of the default logo footprint. */
    public const KEY_RECEIPT_LOGO_SIZE = 'pos.receipt_logo_size';

    public const RECEIPT_LOGO_SIZE_DEFAULT = 100;

    public const RECEIPT_LOGO_SIZE_MIN = 50;

    public const RECEIPT_LOGO_SIZE_MAX = 300;

    /** Print a QR code (and optionally its link) above the receipt's thank-you line. */
    public const KEY_RECEIPT_QR_ENABLED = 'pos.receipt_qr_enabled';

    /** @var string `profile` | `ecommerce` | `custom` — which link the receipt QR code opens */
    public const KEY_RECEIPT_QR_SOURCE = 'pos.receipt_qr_source';

    public const RECEIPT_QR_SOURCES = ['profile', 'ecommerce', 'custom'];

    public const KEY_RECEIPT_QR_CUSTOM_URL = 'pos.receipt_qr_custom_url';

    public const RECEIPT_QR_CUSTOM_URL_MAX = 500;

    /** @var string `qr` (code only) | `qr_url` (code and the link printed under it) */
    public const KEY_RECEIPT_QR_MODE = 'pos.receipt_qr_mode';

    public const RECEIPT_QR_MODES = ['qr', 'qr_url'];

    /** Receipt QR code size as a percentage (50–200) of the default size. */
    public const KEY_RECEIPT_QR_SIZE = 'pos.receipt_qr_size';

    public const RECEIPT_QR_SIZE_DEFAULT = 100;

    public const RECEIPT_QR_SIZE_MIN = 50;

    public const RECEIPT_QR_SIZE_MAX = 200;

    public const KEY_BUSINESS_LOGO_URL = 'business.logo_url';

    /** @var string `before` | `after` — where the currency code sits relative to the amount */
    public const KEY_CURRENCY_POSITION = 'business.currency_position';

    public const KEY_RECEIPT_ADDRESS = 'pos.receipt_address';

    /** @var string `en` | `si` | `ta` */
    public const KEY_RECEIPT_LANGUAGE = 'pos.receipt_language';

    public const KEY_TAX_ENABLED = 'tax.enabled';

    public const KEY_TAX_RATE = 'tax.rate';

    public const KEY_TAX_RULES = 'tax.rules';

    public const KEY_INVOICE_PREFIX = 'invoice.prefix';

    public const KEY_INVOICE_NEXT_NUMBER = 'invoice.next_number';

    public const KEY_DELIVERY_ENABLED = 'delivery.enabled';

    public const KEY_DELIVERY_METHODS = 'delivery.methods';

    public const DELIVERY_METHOD_KEYS = ['dhl', 'fedex', 'uber', 'pickme', 'koobiyo', 'pronto'];

    public const KEY_COURIER_SERVICES = 'courier.services';

    public const COURIER_SERVICE_KEYS = ['courier', 'domex', 'koobiyo', 'pronto', 'citypak'];

    /** When false, purchase orders are skipped; GRNs are created directly. */
    public const KEY_PURCHASE_ORDER_ENABLED = 'pos.purchase_order_enabled';

    /** Purchasing workflow: po_only (PO → GRN), direct_only (GRN without PO), or both. */
    public const KEY_PURCHASING_MODE = 'pos.purchasing_mode';

    public const PURCHASING_MODES = ['po_only', 'direct_only', 'both'];

    /** When false, product rentals are hidden across POS, Sales, and the product form. */
    public const KEY_RENTAL_ENABLED = 'pos.rental_enabled';

    /** When false, dynamic pricing is hidden in the POS Dynamic tab and the product form. */
    public const KEY_DYNAMIC_PRICING_ENABLED = 'pos.dynamic_pricing_enabled';

    /** When false, installments are hidden across POS, Sales, and the product form. */
    public const KEY_INSTALLMENTS_ENABLED = 'pos.installments_enabled';

    /** When true, products can have variants (Color / Size ...). Off by default. */
    public const KEY_PRODUCT_VARIANTS_ENABLED = 'pos.product_variants_enabled';

    /**
     * Services module areas. "Services" = requests, catalog and categories;
     * "Jobs" = repair job orders (Services → Jobs and the POS Jobs tab).
     * Both default on, and at least one must stay on.
     */
    public const KEY_SERVICES_ENABLED = 'services.services_enabled';

    public const KEY_JOBS_ENABLED = 'services.jobs_enabled';

    public const KEY_CUSTOMER_REQUIRE_PHONE = 'pos.customer_require_phone';

    public const KEY_CUSTOMER_REQUIRE_EMAIL = 'pos.customer_require_email';

    public const KEY_CUSTOMER_REQUIRE_ADDRESS = 'pos.customer_require_address';

    public const KEY_SUPPLIER_REQUIRE_PHONE = 'pos.supplier_require_phone';

    public const KEY_SUPPLIER_REQUIRE_EMAIL = 'pos.supplier_require_email';

    public const KEY_SUPPLIER_REQUIRE_ADDRESS = 'pos.supplier_require_address';

    /**
     * @return array{
     *     default_deposit_account_id: ?int,
     *     discount_field_enabled: bool,
     *     checkout_modal_enabled: bool,
     *     display_theme: string,
     *     receipt_header: string,
     *     receipt_footer: string,
     *     show_business_name: bool,
     *     show_business_address: bool,
     *     show_account_info: bool,
     *     payment_settlement_mode: string,
     *     featured_products_limit: int,
     *     featured_categories_limit: int,
     *     show_service_bound_products: bool,
     * }
     */
    public function forBusiness(Business $business): array
    {
        $accountId = $business->getSetting(self::KEY_DEFAULT_DEPOSIT_ACCOUNT, null);
        $accountId = $accountId !== null && $accountId !== '' ? (int) $accountId : null;

        // Never saved (every business from before this switch): on whenever any account
        // setting is in use, so existing shops keep exactly what they had.
        $useDepositAccount = $business->getSetting(self::KEY_USE_DEPOSIT_ACCOUNT, null);
        $useDepositAccount = $useDepositAccount === null
            ? $accountId !== null
                || (bool) $business->getSetting(self::KEY_DONT_SETTLE_TO_ACCOUNT, false)
                || $business->getSetting(self::KEY_PAYMENT_SETTLEMENT_MODE, 'immediate') === 'end_of_day'
            : filter_var($useDepositAccount, FILTER_VALIDATE_BOOLEAN);
        if (! $useDepositAccount) {
            // Every reader (sales, credit payments, cheques, job advances) sees no account
            $accountId = null;
        }

        $theme = (string) $business->getSetting(self::KEY_DISPLAY_THEME, 'inherit');
        if (! in_array($theme, ['inherit', 'light', 'dark'], true)) {
            $theme = 'inherit';
        }

        return [
            // Business profile
            'business_name'    => (string) $business->name,
            'slug'             => Str::slug($business->name),
            'currency'         => (string) ($business->getSetting('business.currency', '') ?: ''),
            'currency_position' => (function () use ($business) {
                $v = strtolower(trim((string) ($business->getSetting(self::KEY_CURRENCY_POSITION, 'after') ?: 'after')));
                return in_array($v, ['before', 'after'], true) ? $v : 'after';
            })(),
            'timezone'         => (string) ($business->getSetting('business.timezone', '') ?: ''),
            'business_logo_url' => $this->corsSafeMediaUrl((string) ($business->getSetting(self::KEY_BUSINESS_LOGO_URL, '') ?: ''), $business->id),
            // POS
            'use_deposit_account'        => $useDepositAccount,
            'default_deposit_account_id' => $accountId,
            'discount_field_enabled' => (bool) $business->getSetting(self::KEY_DISCOUNT_FIELD_ENABLED, false),
            'checkout_modal_enabled' => (bool) $business->getSetting(self::KEY_CHECKOUT_MODAL_ENABLED, false),
            'display_theme' => $theme,
            'receipt_header' => (string) $business->getSetting(self::KEY_RECEIPT_HEADER, ''),
            'receipt_footer' => (string) $business->getSetting(self::KEY_RECEIPT_FOOTER, 'Thank you for your purchase!'),
            'show_business_name' => (bool) $business->getSetting(self::KEY_SHOW_BUSINESS_NAME, true),
            'show_business_address' => (bool) $business->getSetting(self::KEY_SHOW_BUSINESS_ADDRESS, false),
            'receipt_paper_width' => (function () use ($business) {
                $v = (string) ($business->getSetting(self::KEY_RECEIPT_PAPER_WIDTH, '80') ?: '80');
                return in_array($v, ['58', '80'], true) ? $v : '80';
            })(),
            'receipt_address_line' => (string) ($business->getSetting(self::KEY_RECEIPT_ADDRESS, '') ?: ''),
            'receipt_language'    => (function () use ($business) {
                $v = strtolower(trim((string) ($business->getSetting(self::KEY_RECEIPT_LANGUAGE, 'en') ?: 'en')));
                return in_array($v, ['en', 'si', 'ta'], true) ? $v : 'en';
            })(),
            'show_account_info' => (bool) $business->getSetting(self::KEY_SHOW_ACCOUNT_INFO, true),
            'payment_settlement_mode' => $useDepositAccount
                ? (string) $business->getSetting(self::KEY_PAYMENT_SETTLEMENT_MODE, 'immediate')
                : 'immediate',
            'featured_products_limit' => max(0, (int) $business->getSetting(self::KEY_FEATURED_PRODUCTS_LIMIT, 0)),
            'featured_categories_limit' => max(0, (int) $business->getSetting(self::KEY_FEATURED_CATEGORIES_LIMIT, 0)),
            'show_service_bound_products' => (bool) $business->getSetting(self::KEY_SHOW_SERVICE_BOUND_PRODUCTS, true),
            // No opening float / cash drawer when the business does not use accounts
            'dont_settle_to_account'     => $useDepositAccount && (bool) $business->getSetting(self::KEY_DONT_SETTLE_TO_ACCOUNT, false),
            'stock_selection_mode'       => (function () use ($business) {
                $v = strtolower(trim((string) ($business->getSetting(self::KEY_STOCK_SELECTION_MODE, 'fifo') ?: 'fifo')));
                return in_array($v, ['fifo', 'choose', 'last_price'], true) ? $v : 'fifo';
            })(),
            'choose_price'               => (bool) $business->getSetting(self::KEY_CHOOSE_PRICE, false),
            'receipt_logo_url'           => $this->corsSafeMediaUrl((string) ($business->getSetting(self::KEY_RECEIPT_LOGO_URL, '') ?: ''), $business->id),
            'receipt_mode'               => (function () use ($business) {
                $v = strtolower(trim((string) ($business->getSetting(self::KEY_RECEIPT_MODE, 'bill') ?: 'bill')));
                return in_array($v, ['bill', 'invoice'], true) ? $v : 'bill';
            })(),
            'receipt_margin_top'         => $this->receiptMargin($business, 'top'),
            'receipt_margin_right'       => $this->receiptMargin($business, 'right'),
            'receipt_margin_bottom'      => $this->receiptMargin($business, 'bottom'),
            'receipt_margin_left'        => $this->receiptMargin($business, 'left'),
            'receipt_logo_gap'           => $this->clampReceiptMargin($business->getSetting(self::KEY_RECEIPT_LOGO_GAP, self::RECEIPT_LOGO_GAP_DEFAULT_MM)),
            'receipt_logo_size'          => $this->clampReceiptLogoSize($business->getSetting(self::KEY_RECEIPT_LOGO_SIZE, self::RECEIPT_LOGO_SIZE_DEFAULT)),
            'receipt_qr_enabled'         => (bool) $business->getSetting(self::KEY_RECEIPT_QR_ENABLED, false),
            'receipt_qr_source'          => $this->oneOf($business->getSetting(self::KEY_RECEIPT_QR_SOURCE, 'profile'), self::RECEIPT_QR_SOURCES, 'profile'),
            'receipt_qr_custom_url'      => (string) ($business->getSetting(self::KEY_RECEIPT_QR_CUSTOM_URL, '') ?: ''),
            'receipt_qr_mode'            => $this->oneOf($business->getSetting(self::KEY_RECEIPT_QR_MODE, 'qr_url'), self::RECEIPT_QR_MODES, 'qr_url'),
            'receipt_qr_size'            => $this->clampReceiptQrSize($business->getSetting(self::KEY_RECEIPT_QR_SIZE, self::RECEIPT_QR_SIZE_DEFAULT)),
            // Worked out, not stored: the links the receipt QR code can point at
            'receipt_qr_links'           => $this->receiptQrLinks($business),
            // Branch / warehouse
            'multi_warehouse_branch'   => (bool) $business->getSetting('business.multi_warehouse_branch', false),
            'branch_product_separate'  => (bool) $business->getSetting('business.branch_product_separate', false),
            'branch_stock_separate'    => (bool) $business->getSetting('business.branch_stock_separate', false),
            'branch_pos_separate'      => (bool) $business->getSetting('business.branch_pos_separate', false),
            // Tax
            'tax_enabled'   => (bool) $business->getSetting(self::KEY_TAX_ENABLED, false),
            'tax_rules'     => (function () use ($business) {
                $raw   = $business->getSetting(self::KEY_TAX_RULES, []);
                $rules = is_array($raw) ? $raw : (is_string($raw) ? (json_decode($raw, true) ?? []) : []);
                return array_values(array_filter($rules, fn ($r) => is_array($r) && isset($r['name'], $r['type'], $r['value'])));
            })(),
            // Invoice
            'invoice_prefix'      => (string) ($business->getSetting(self::KEY_INVOICE_PREFIX, 'INV') ?: 'INV'),
            'invoice_next_number' => max(1, (int) $business->getSetting(self::KEY_INVOICE_NEXT_NUMBER, 1)),
            // Delivery
            'delivery_enabled' => (bool) $business->getSetting(self::KEY_DELIVERY_ENABLED, false),
            'delivery_methods' => (function () use ($business): array {
                $raw = $business->getSetting(self::KEY_DELIVERY_METHODS, []);
                $methods = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) ?? [] : []);
                return array_values(array_intersect($methods, self::DELIVERY_METHOD_KEYS));
            })(),
            // Courier services
            'courier_services' => (function () use ($business): array {
                $raw   = $business->getSetting(self::KEY_COURIER_SERVICES, []);
                $saved = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) ?? [] : []);
                $out   = [];
                foreach (self::COURIER_SERVICE_KEYS as $key) {
                    $svc = $saved[$key] ?? [];
                    $out[$key] = ['enabled' => !empty($svc['enabled']), 'charge' => isset($svc['charge']) ? (float) $svc['charge'] : 0];
                }
                return $out;
            })(),
            // Purchasing
            'purchasing_mode'        => $this->resolvePurchasingMode($business),
            'purchase_order_enabled' => $this->resolvePurchasingMode($business) !== 'direct_only',
            'grn_payment_source'     => $this->grnPaymentSettlement->defaultPaymentSource($business),
            // Rentals
            'rental_enabled' => (bool) $business->getSetting(self::KEY_RENTAL_ENABLED, true),
            // Dynamic pricing / installments
            'dynamic_pricing_enabled' => (bool) $business->getSetting(self::KEY_DYNAMIC_PRICING_ENABLED, true),
            'installments_enabled'    => (bool) $business->getSetting(self::KEY_INSTALLMENTS_ENABLED, true),
            // Product variants
            'product_variants_enabled' => (bool) $business->getSetting(self::KEY_PRODUCT_VARIANTS_ENABLED, false),
            // Services module areas
            'services_enabled' => (bool) $business->getSetting(self::KEY_SERVICES_ENABLED, true),
            'jobs_enabled'     => (bool) $business->getSetting(self::KEY_JOBS_ENABLED, true),
            // Customers
            'customer_require_phone'   => (bool) $business->getSetting(self::KEY_CUSTOMER_REQUIRE_PHONE, false),
            'customer_require_email'   => (bool) $business->getSetting(self::KEY_CUSTOMER_REQUIRE_EMAIL, false),
            'customer_require_address' => (bool) $business->getSetting(self::KEY_CUSTOMER_REQUIRE_ADDRESS, false),
            // Suppliers
            'supplier_require_phone'   => (bool) $business->getSetting(self::KEY_SUPPLIER_REQUIRE_PHONE, false),
            'supplier_require_email'   => (bool) $business->getSetting(self::KEY_SUPPLIER_REQUIRE_EMAIL, false),
            'supplier_require_address' => (bool) $business->getSetting(self::KEY_SUPPLIER_REQUIRE_ADDRESS, false),
        ];
    }

    /**
     * Partner keys the business has individually enabled under Settings → Delivery.
     * Empty when delivery is not enabled at all.
     *
     * @return list<string>
     */
    private function receiptMargin(Business $business, string $side): float
    {
        return $this->clampReceiptMargin($business->getSetting('pos.receipt_margin_'.$side, 0));
    }

    private function clampReceiptMargin(mixed $value): float
    {
        return round(min(self::RECEIPT_MARGIN_MAX_MM, max(0, (float) $value)), 1);
    }

    private function clampReceiptLogoSize(mixed $value): int
    {
        if (! is_numeric($value)) {
            return self::RECEIPT_LOGO_SIZE_DEFAULT;
        }

        return (int) round(min(self::RECEIPT_LOGO_SIZE_MAX, max(self::RECEIPT_LOGO_SIZE_MIN, (float) $value)));
    }

    private function clampReceiptQrSize(mixed $value): int
    {
        if (! is_numeric($value)) {
            return self::RECEIPT_QR_SIZE_DEFAULT;
        }

        return (int) round(min(self::RECEIPT_QR_SIZE_MAX, max(self::RECEIPT_QR_SIZE_MIN, (float) $value)));
    }

    private function oneOf(mixed $value, array $allowed, string $default): string
    {
        $v = strtolower(trim((string) ($value ?? '')));

        return in_array($v, $allowed, true) ? $v : $default;
    }

    /**
     * The links a receipt QR code can open: the business profile page and the online
     * store. Read only - nothing is created when the business has no page or store yet.
     *
     * @return array{profile_url: ?string, profile_published: bool, ecommerce_enabled: bool, ecommerce_url: ?string, ecommerce_published: bool}
     */
    public function receiptQrLinks(Business $business): array
    {
        $links = [
            'profile_url'         => null,
            'profile_published'   => false,
            'ecommerce_enabled'   => $this->ecommerceEnabled($business),
            'ecommerce_url'       => null,
            'ecommerce_published' => false,
        ];

        try {
            $page = Schema::hasTable('business_public_pages')
                ? BusinessPublicPage::where('business_id', $business->id)->first()
                : null;
            if ($page && filled($page->slug)) {
                $links['profile_url']       = $page->publicUrl();
                $links['profile_published'] = (bool) $page->is_published;
            }
        } catch (\Throwable) {
            // Business profile pages not installed - the option just shows as unavailable
        }

        if ($links['ecommerce_enabled'] && class_exists(EcomStore::class) && Schema::hasTable('ecom_stores')) {
            try {
                $store = EcomStore::where('business_id', $business->id)->first();
                if ($store && filled($store->slug)) {
                    $links['ecommerce_url']       = $store->publicUrl();
                    $links['ecommerce_published'] = (bool) $store->is_published;
                }
            } catch (\Throwable) {
                // E-commerce module not installed
            }
        }

        return $links;
    }

    /** E-commerce is on when the business's package allows it and the business switched it on. */
    private function ecommerceEnabled(Business $business): bool
    {
        try {
            $stored = $business->getSetting('business.features') ?? [];
            $stored = is_array($stored) ? $stored : (is_string($stored) ? (json_decode($stored, true) ?? []) : []);

            return ! empty($stored['ecommerce']) && in_array('ecommerce', $business->effectiveFeatureKeys(), true);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Trimmed http(s) link, `https://` added when the scheme is missing; '' when it is not a link. */
    private function normalizeReceiptQrUrl(mixed $value): string
    {
        $url = trim((string) ($value ?? ''));
        if ($url === '') {
            return '';
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.ltrim($url, '/');
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? substr($url, 0, self::RECEIPT_QR_CUSTOM_URL_MAX) : '';
    }

    /**
     * The Services / Repair Jobs on-off state after applying $data, or null when
     * $data touches neither. At least one of the two has to stay on.
     *
     * @return array{services: bool, jobs: bool}|null
     *
     * @throws ValidationException
     */
    private function resolveServiceAreas(Business $business, array $data): ?array
    {
        if (! array_key_exists('services_enabled', $data) && ! array_key_exists('jobs_enabled', $data)) {
            return null;
        }

        $services = array_key_exists('services_enabled', $data)
            ? filter_var($data['services_enabled'], FILTER_VALIDATE_BOOLEAN)
            : (bool) $business->getSetting(self::KEY_SERVICES_ENABLED, true);
        $jobs = array_key_exists('jobs_enabled', $data)
            ? filter_var($data['jobs_enabled'], FILTER_VALIDATE_BOOLEAN)
            : (bool) $business->getSetting(self::KEY_JOBS_ENABLED, true);

        if (! $services && ! $jobs) {
            throw ValidationException::withMessages([
                'jobs_enabled' => "Services and Repair Jobs can't both be turned off. Keep at least one on.",
            ]);
        }

        return ['services' => $services, 'jobs' => $jobs];
    }

    /** Current purchasing mode, falling back to the legacy purchase_order_enabled flag. */
    private function resolvePurchasingMode(Business $business): string
    {
        $mode = $business->getSetting(self::KEY_PURCHASING_MODE);
        if (is_string($mode) && in_array($mode, self::PURCHASING_MODES, true)) {
            return $mode;
        }

        return (bool) $business->getSetting(self::KEY_PURCHASE_ORDER_ENABLED, true) ? 'po_only' : 'direct_only';
    }

    public function enabledDeliveryMethodKeys(Business $business): array
    {
        if (! (bool) $business->getSetting(self::KEY_DELIVERY_ENABLED, false)) {
            return [];
        }

        $raw = $business->getSetting(self::KEY_DELIVERY_METHODS, []);
        $methods = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) ?? [] : []);

        return array_values(array_intersect($methods, self::DELIVERY_METHOD_KEYS));
    }

    /**
     * @param  array{
     *     default_deposit_account_id?: int|string|null,
     *     discount_field_enabled?: bool|string|null,
     *     display_theme?: string|null,
     *     receipt_header?: string|null,
     *     receipt_footer?: string|null,
     *     show_business_name?: bool|string|null,
     *     show_business_address?: bool|string|null,
     *     show_account_info?: bool|string|null,
     * }  $data
     */
    public function saveForBusiness(Business $business, array $data): void
    {
        // Validate first so a rejected change doesn't leave other settings half-saved
        $serviceAreas = $this->resolveServiceAreas($business, $data);

        if (array_key_exists('default_deposit_account_id', $data)) {
            $rawAccount = $data['default_deposit_account_id'];
            if ($rawAccount === null || $rawAccount === '') {
                $business->setSetting(self::KEY_DEFAULT_DEPOSIT_ACCOUNT, null);
            } else {
                $accountId = (int) $rawAccount;
                $exists = Account::query()
                    ->whereKey($accountId)
                    ->where('business_id', $business->id)
                    ->exists();
                if ($exists) {
                    $business->setSetting(self::KEY_DEFAULT_DEPOSIT_ACCOUNT, $accountId);
                    // Picking an account (web POS, setup wizards) switches accounts on,
                    // unless this same request turns them off
                    if (! array_key_exists('use_deposit_account', $data)) {
                        $business->setSetting(self::KEY_USE_DEPOSIT_ACCOUNT, true);
                    }
                }
            }
        }

        // Older desktop / mobile builds don't send the switch: turning on the cash drawer
        // or end-of-day settlement there must still work
        if (! array_key_exists('use_deposit_account', $data)
            && (filter_var($data['dont_settle_to_account'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || ($data['payment_settlement_mode'] ?? null) === 'end_of_day')) {
            $business->setSetting(self::KEY_USE_DEPOSIT_ACCOUNT, true);
        }

        if (array_key_exists('use_deposit_account', $data) && $data['use_deposit_account'] !== null) {
            $business->setSetting(
                self::KEY_USE_DEPOSIT_ACCOUNT,
                filter_var($data['use_deposit_account'], FILTER_VALIDATE_BOOLEAN),
            );
        }

        if (array_key_exists('discount_field_enabled', $data)) {
            $business->setSetting(
                self::KEY_DISCOUNT_FIELD_ENABLED,
                filter_var($data['discount_field_enabled'], FILTER_VALIDATE_BOOLEAN),
            );
        }

        if (array_key_exists('checkout_modal_enabled', $data)) {
            $business->setSetting(
                self::KEY_CHECKOUT_MODAL_ENABLED,
                filter_var($data['checkout_modal_enabled'], FILTER_VALIDATE_BOOLEAN),
            );
        }

        if (array_key_exists('display_theme', $data)) {
            $theme = strtolower(trim((string) ($data['display_theme'] ?? 'light')));
            if (! in_array($theme, ['inherit', 'light', 'dark'], true)) {
                $theme = 'light';
            }
            $business->setSetting(self::KEY_DISPLAY_THEME, $theme);
        }

        if (array_key_exists('receipt_header', $data)) {
            $business->setSetting(self::KEY_RECEIPT_HEADER, substr(trim((string) ($data['receipt_header'] ?? '')), 0, 200));
        }
        if (array_key_exists('receipt_footer', $data)) {
            $business->setSetting(self::KEY_RECEIPT_FOOTER, substr(trim((string) ($data['receipt_footer'] ?? '')), 0, 200));
        }
        if (array_key_exists('show_business_name', $data)) {
            $business->setSetting(self::KEY_SHOW_BUSINESS_NAME, filter_var($data['show_business_name'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('show_business_address', $data)) {
            $business->setSetting(self::KEY_SHOW_BUSINESS_ADDRESS, filter_var($data['show_business_address'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('show_account_info', $data)) {
            $business->setSetting(self::KEY_SHOW_ACCOUNT_INFO, filter_var($data['show_account_info'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('receipt_paper_width', $data)) {
            $width = (string) ($data['receipt_paper_width'] ?? '80');
            $business->setSetting(self::KEY_RECEIPT_PAPER_WIDTH, in_array($width, ['58', '80'], true) ? $width : '80');
        }
        if (array_key_exists('receipt_address_line', $data)) {
            $business->setSetting(self::KEY_RECEIPT_ADDRESS, substr(trim((string) ($data['receipt_address_line'] ?? '')), 0, 300));
        }
        if (array_key_exists('receipt_language', $data)) {
            $lang = strtolower(trim((string) ($data['receipt_language'] ?? 'en')));
            $business->setSetting(self::KEY_RECEIPT_LANGUAGE, in_array($lang, ['en', 'si', 'ta'], true) ? $lang : 'en');
        }

        if (array_key_exists('payment_settlement_mode', $data)) {
            $mode = strtolower(trim((string) ($data['payment_settlement_mode'] ?? 'immediate')));
            if (!in_array($mode, ['immediate', 'end_of_day'], true)) {
                $mode = 'immediate';
            }
            $business->setSetting(self::KEY_PAYMENT_SETTLEMENT_MODE, $mode);
        }

        if (array_key_exists('featured_products_limit', $data)) {
            $productsLimit = max(0, (int) ($data['featured_products_limit'] ?? 0));
            $business->setSetting(self::KEY_FEATURED_PRODUCTS_LIMIT, $productsLimit > 0 ? $productsLimit : null);
        }

        if (array_key_exists('featured_categories_limit', $data)) {
            $categoriesLimit = max(0, (int) ($data['featured_categories_limit'] ?? 0));
            $business->setSetting(self::KEY_FEATURED_CATEGORIES_LIMIT, $categoriesLimit > 0 ? $categoriesLimit : null);
        }

        if (array_key_exists('show_service_bound_products', $data)) {
            $business->setSetting(
                self::KEY_SHOW_SERVICE_BOUND_PRODUCTS,
                filter_var($data['show_service_bound_products'], FILTER_VALIDATE_BOOLEAN),
            );
        }

        if (array_key_exists('dont_settle_to_account', $data)) {
            $business->setSetting(
                self::KEY_DONT_SETTLE_TO_ACCOUNT,
                filter_var($data['dont_settle_to_account'] ?? false, FILTER_VALIDATE_BOOLEAN),
            );
        }

        if (array_key_exists('stock_selection_mode', $data)) {
            $mode = strtolower(trim((string) ($data['stock_selection_mode'] ?? 'fifo')));
            if (!in_array($mode, ['fifo', 'choose', 'last_price'], true)) {
                $mode = 'fifo';
            }
            $business->setSetting(self::KEY_STOCK_SELECTION_MODE, $mode);
        }

        if (array_key_exists('choose_price', $data)) {
            $business->setSetting(
                self::KEY_CHOOSE_PRICE,
                filter_var($data['choose_price'] ?? false, FILTER_VALIDATE_BOOLEAN),
            );
        }

        if (array_key_exists('receipt_mode', $data)) {
            $receiptMode = strtolower(trim((string) ($data['receipt_mode'] ?? 'bill')));
            $business->setSetting(self::KEY_RECEIPT_MODE, in_array($receiptMode, ['bill', 'invoice'], true) ? $receiptMode : 'bill');
        }

        if (array_key_exists('receipt_logo_url', $data)) {
            $business->setSetting(self::KEY_RECEIPT_LOGO_URL, $data['receipt_logo_url'] ? trim((string) $data['receipt_logo_url']) : null);
        }

        foreach (self::RECEIPT_MARGIN_SIDES as $side) {
            if (array_key_exists('receipt_margin_'.$side, $data)) {
                $business->setSetting('pos.receipt_margin_'.$side, $this->clampReceiptMargin($data['receipt_margin_'.$side] ?? 0));
            }
        }

        if (array_key_exists('receipt_logo_gap', $data)) {
            $business->setSetting(self::KEY_RECEIPT_LOGO_GAP, $this->clampReceiptMargin($data['receipt_logo_gap'] ?? self::RECEIPT_LOGO_GAP_DEFAULT_MM));
        }

        if (array_key_exists('receipt_logo_size', $data)) {
            $business->setSetting(self::KEY_RECEIPT_LOGO_SIZE, $this->clampReceiptLogoSize($data['receipt_logo_size'] ?? self::RECEIPT_LOGO_SIZE_DEFAULT));
        }

        if (array_key_exists('receipt_qr_enabled', $data)) {
            $business->setSetting(self::KEY_RECEIPT_QR_ENABLED, filter_var($data['receipt_qr_enabled'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('receipt_qr_source', $data)) {
            $business->setSetting(self::KEY_RECEIPT_QR_SOURCE, $this->oneOf($data['receipt_qr_source'], self::RECEIPT_QR_SOURCES, 'profile'));
        }
        if (array_key_exists('receipt_qr_custom_url', $data)) {
            $business->setSetting(self::KEY_RECEIPT_QR_CUSTOM_URL, $this->normalizeReceiptQrUrl($data['receipt_qr_custom_url']));
        }
        if (array_key_exists('receipt_qr_mode', $data)) {
            $business->setSetting(self::KEY_RECEIPT_QR_MODE, $this->oneOf($data['receipt_qr_mode'], self::RECEIPT_QR_MODES, 'qr_url'));
        }
        if (array_key_exists('receipt_qr_size', $data)) {
            $business->setSetting(self::KEY_RECEIPT_QR_SIZE, $this->clampReceiptQrSize($data['receipt_qr_size'] ?? self::RECEIPT_QR_SIZE_DEFAULT));
        }

        if (array_key_exists('business_logo_url', $data)) {
            $business->setSetting(self::KEY_BUSINESS_LOGO_URL, $data['business_logo_url'] ? trim((string) $data['business_logo_url']) : null);
        }

        // Branch / warehouse
        if (array_key_exists('multi_warehouse_branch', $data)) {
            $business->setSetting('business.multi_warehouse_branch', filter_var($data['multi_warehouse_branch'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('branch_product_separate', $data)) {
            $business->setSetting('business.branch_product_separate', filter_var($data['branch_product_separate'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('branch_stock_separate', $data)) {
            $business->setSetting('business.branch_stock_separate', filter_var($data['branch_stock_separate'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('branch_pos_separate', $data)) {
            $business->setSetting('business.branch_pos_separate', filter_var($data['branch_pos_separate'], FILTER_VALIDATE_BOOLEAN));
        }

        // Tax
        if (array_key_exists('tax_enabled', $data)) {
            $business->setSetting(self::KEY_TAX_ENABLED, filter_var($data['tax_enabled'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('tax_rules', $data)) {
            $rules = is_array($data['tax_rules']) ? $data['tax_rules'] : [];
            $sanitized = [];
            foreach ($rules as $r) {
                if (! is_array($r)) { continue; }
                $name  = substr(trim((string) ($r['name'] ?? '')), 0, 50);
                $type  = in_array($r['type'] ?? '', ['percentage', 'flat'], true) ? $r['type'] : 'percentage';
                $value = max(0, (float) ($r['value'] ?? 0));
                $id    = isset($r['id']) ? substr((string) $r['id'], 0, 36) : (string) \Illuminate\Support\Str::uuid();
                if ($name !== '') {
                    $sanitized[] = ['id' => $id, 'name' => $name, 'type' => $type, 'value' => $value];
                }
            }
            $business->setSetting(self::KEY_TAX_RULES, $sanitized);
        }

        // Invoice
        if (array_key_exists('invoice_prefix', $data)) {
            $prefix = strtoupper(trim((string) ($data['invoice_prefix'] ?? 'INV')));
            $business->setSetting(self::KEY_INVOICE_PREFIX, $prefix !== '' ? $prefix : 'INV');
        }
        if (array_key_exists('invoice_next_number', $data)) {
            $next = max(1, (int) ($data['invoice_next_number'] ?? 1));
            $business->setSetting(self::KEY_INVOICE_NEXT_NUMBER, $next);
        }

        // Delivery
        if (array_key_exists('delivery_enabled', $data)) {
            $business->setSetting(self::KEY_DELIVERY_ENABLED, filter_var($data['delivery_enabled'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('delivery_methods', $data)) {
            $methods = is_array($data['delivery_methods']) ? $data['delivery_methods'] : [];
            $business->setSetting(
                self::KEY_DELIVERY_METHODS,
                array_values(array_intersect($methods, self::DELIVERY_METHOD_KEYS)),
            );
        }

        // Courier services
        if (array_key_exists('courier_services', $data) && is_array($data['courier_services'])) {
            $services = [];
            foreach (self::COURIER_SERVICE_KEYS as $key) {
                $svc = $data['courier_services'][$key] ?? [];
                $services[$key] = ['enabled' => !empty($svc['enabled']), 'charge' => isset($svc['charge']) ? max(0, (float) $svc['charge']) : 0];
            }
            $business->setSetting(self::KEY_COURIER_SERVICES, $services);
        }

        // Purchasing workflow
        if (array_key_exists('purchasing_mode', $data) && in_array($data['purchasing_mode'], self::PURCHASING_MODES, true)) {
            $business->setSetting(self::KEY_PURCHASING_MODE, $data['purchasing_mode']);
            $business->setSetting(self::KEY_PURCHASE_ORDER_ENABLED, $data['purchasing_mode'] !== 'direct_only');
        } elseif (array_key_exists('purchase_order_enabled', $data)) {
            // Legacy clients: true → PO only, false → direct GRN only.
            $enabled = filter_var($data['purchase_order_enabled'], FILTER_VALIDATE_BOOLEAN);
            $business->setSetting(self::KEY_PURCHASE_ORDER_ENABLED, $enabled);
            $business->setSetting(self::KEY_PURCHASING_MODE, $enabled ? 'po_only' : 'direct_only');
        }

        if (array_key_exists('grn_payment_source', $data)) {
            $source = strtolower(trim((string) ($data['grn_payment_source'] ?? 'account')));
            $business->setSetting(
                GrnPaymentSettlementService::SETTING_GRN_PAYMENT_SOURCE,
                in_array($source, ['account', 'expense'], true) ? $source : 'account',
            );
        }

        // Rentals
        if (array_key_exists('rental_enabled', $data)) {
            $business->setSetting(self::KEY_RENTAL_ENABLED, filter_var($data['rental_enabled'], FILTER_VALIDATE_BOOLEAN));
        }

        // Dynamic pricing / installments
        if (array_key_exists('dynamic_pricing_enabled', $data)) {
            $business->setSetting(self::KEY_DYNAMIC_PRICING_ENABLED, filter_var($data['dynamic_pricing_enabled'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('installments_enabled', $data)) {
            $business->setSetting(self::KEY_INSTALLMENTS_ENABLED, filter_var($data['installments_enabled'], FILTER_VALIDATE_BOOLEAN));
        }

        // Product variants
        if (array_key_exists('product_variants_enabled', $data)) {
            $business->setSetting(self::KEY_PRODUCT_VARIANTS_ENABLED, filter_var($data['product_variants_enabled'], FILTER_VALIDATE_BOOLEAN));
        }

        // Services module areas (checked at the top of this method)
        if ($serviceAreas !== null) {
            $business->setSetting(self::KEY_SERVICES_ENABLED, $serviceAreas['services']);
            $business->setSetting(self::KEY_JOBS_ENABLED, $serviceAreas['jobs']);
        }

        // Customers
        if (array_key_exists('customer_require_phone', $data)) {
            $business->setSetting(self::KEY_CUSTOMER_REQUIRE_PHONE, filter_var($data['customer_require_phone'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('customer_require_email', $data)) {
            $business->setSetting(self::KEY_CUSTOMER_REQUIRE_EMAIL, filter_var($data['customer_require_email'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('customer_require_address', $data)) {
            $business->setSetting(self::KEY_CUSTOMER_REQUIRE_ADDRESS, filter_var($data['customer_require_address'], FILTER_VALIDATE_BOOLEAN));
        }

        // Suppliers
        if (array_key_exists('supplier_require_phone', $data)) {
            $business->setSetting(self::KEY_SUPPLIER_REQUIRE_PHONE, filter_var($data['supplier_require_phone'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('supplier_require_email', $data)) {
            $business->setSetting(self::KEY_SUPPLIER_REQUIRE_EMAIL, filter_var($data['supplier_require_email'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('supplier_require_address', $data)) {
            $business->setSetting(self::KEY_SUPPLIER_REQUIRE_ADDRESS, filter_var($data['supplier_require_address'], FILTER_VALIDATE_BOOLEAN));
        }

        // Business profile
        if (isset($data['business_name']) && trim($data['business_name']) !== '') {
            $business->name = trim($data['business_name']);
            $business->save();
        }
        if (array_key_exists('currency', $data)) {
            $business->setSetting('business.currency', strtoupper(trim((string) ($data['currency'] ?? ''))));
        }
        if (array_key_exists('currency_position', $data)) {
            $position = strtolower(trim((string) ($data['currency_position'] ?? 'after')));
            $business->setSetting(self::KEY_CURRENCY_POSITION, in_array($position, ['before', 'after'], true) ? $position : 'after');
        }
        if (array_key_exists('timezone', $data)) {
            $business->setSetting('business.timezone', trim((string) ($data['timezone'] ?? '')));
        }
    }

    /** Stores an uploaded logo file for the business and returns its public URL. */
    public function uploadBusinessLogo(Business $business, UploadedFile $file): string
    {
        $oldUrl  = (string) ($business->getSetting(self::KEY_BUSINESS_LOGO_URL, '') ?: '');
        $oldPath = $this->businessLogoPathFromUrl($oldUrl, $business->id);

        $path     = $file->store('business-logos/'.$business->id, 'public');
        $filename = basename($path);
        // Routed through PosMediaApiController rather than the raw `storage/` symlink so the
        // response carries CORS headers — the symlinked path is served directly by the
        // webserver and never reaches Laravel, which breaks Flutter Web's cross-origin fetch.
        $url = route('api.media.business-logo', ['business' => $business->id, 'filename' => $filename]);
        $business->setSetting(self::KEY_BUSINESS_LOGO_URL, $url);

        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return $url;
    }

    /**
     * Stores an uploaded receipt logo (web Settings → Receipt Setting) and returns its public URL.
     * Served through the CORS-safe media proxy so POS Lite / Flutter clients can load it too.
     */
    public function uploadReceiptLogo(Business $business, UploadedFile $file): string
    {
        $oldUrl = (string) ($business->getSetting(self::KEY_RECEIPT_LOGO_URL, '') ?: '');

        $path = $file->store('receipt-logos/'.$business->id, 'public');
        $url  = route('api.media.business-file', ['business' => $business->id, 'path' => $path]);
        $business->setSetting(self::KEY_RECEIPT_LOGO_URL, $url);

        $this->deleteStoredReceiptLogo($oldUrl, $business->id);

        return $url;
    }

    /** Clears the receipt logo, deleting the file when it was one we uploaded. */
    public function removeReceiptLogo(Business $business): void
    {
        $oldUrl = (string) ($business->getSetting(self::KEY_RECEIPT_LOGO_URL, '') ?: '');
        $business->setSetting(self::KEY_RECEIPT_LOGO_URL, null);
        $this->deleteStoredReceiptLogo($oldUrl, $business->id);
    }

    private function deleteStoredReceiptLogo(string $url, int $businessId): void
    {
        if ($url === '' || ! preg_match('#/receipt-logos/'.$businessId.'/([A-Za-z0-9._-]+)$#', $url, $m)) {
            return;
        }

        $path = 'receipt-logos/'.$businessId.'/'.$m[1];
        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /** Maps a previously-uploaded logo URL back to its storage path, or null if it wasn't one we stored. */
    private function businessLogoPathFromUrl(string $url, int $businessId): ?string
    {
        if ($url === '' || ! preg_match('#/business-logos/'.$businessId.'/([A-Za-z0-9._-]+)$#', $url, $m)) {
            return null;
        }

        return 'business-logos/'.$businessId.'/'.$m[1];
    }

    /**
     * Rewrites a stored logo/image URL that points at the raw `storage/` symlink into the
     * CORS-safe media proxy. Older uploads (e.g. picked via the file manager, before the
     * dedicated logo endpoint existed) were saved as direct `/storage/...` links, which the
     * webserver serves without CORS headers — that breaks Flutter Web's cross-origin image
     * fetch even though the file loads fine natively or via `<img>`. URLs already served
     * through `/api/media/...` (new uploads, or external links) pass through unchanged.
     */
    private function corsSafeMediaUrl(string $url, int $businessId): string
    {
        if ($url === '' || str_contains($url, '/api/media/')) {
            return $url;
        }

        if (! preg_match('#/storage/([A-Za-z0-9_-]+/'.$businessId.'/.+)$#', $url, $m)) {
            return $url;
        }

        return route('api.media.business-file', ['business' => $businessId, 'path' => $m[1]]);
    }
}
