<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Support\RichText;

/**
 * Public, read-only Shop API (/api/v1/shop/{slug}/...). Custom website templates and
 * exported websites hosted on another server read the store and its products from here,
 * and send orders, tracking and contact messages to the matching POST endpoints.
 * Field names are a public contract (documented in the starter template's API.md):
 * add fields, never rename or remove them.
 */
class ShopApiService
{
    /** Bumped only when a response shape changes in a way old templates cannot handle. */
    public const VERSION = 1;

    public function __construct(
        private readonly StorefrontService $storefront,
        private readonly SlideService      $slides,
    ) {}

    /** Store details, settings and page content a website needs to draw itself and its checkout. */
    public function store(Store $store): array
    {
        $open = (bool) $store->is_published;

        return [
            'api_version'      => self::VERSION,
            'name'             => $store->name,
            'slug'             => $store->slug,
            'url'              => $store->publicUrl(),
            'is_published'     => $open,
            'tagline'          => $store->tagline,
            'about'            => $store->about,
            'logo_url'         => $store->logo_url,
            'banner_url'       => $store->banner_url,
            'theme_color'      => $store->theme_color ?: '#7c3aed',
            'currency'         => $store->currency ?: '',
            'announcement'     => $store->announcement,
            'seo'              => ['title' => $store->seo_title ?: $store->name, 'description' => $store->seo_description],
            'contact'          => [
                'email'          => $store->contact_email,
                'phone'          => $store->contact_phone,
                'whatsapp'       => $store->whatsapp_number,
                'whatsapp_link'  => $store->whatsappLink(),
                'address'        => $store->address,
                'business_hours' => $store->business_hours,
                'map_link'       => Store::mapLink(Store::cleanMap($store->map_url) ?: $store->address),
            ],
            'socials'          => (object) $store->socialLinks(),
            'shipping'         => [
                'flat_rate'  => (float) $store->shipping_flat_rate,
                'local_rate' => (float) $store->local_shipping_rate,
                'towns'      => $store->shopTowns(),
                'free_over'  => $store->free_shipping_over !== null ? (float) $store->free_shipping_over : null,
            ],
            'min_order_amount' => $store->min_order_amount !== null ? (float) $store->min_order_amount : null,
            'payment_methods'  => $open ? $this->storefront->paymentOptions($store) : [],
            // Cleaned HTML, safe to insert.
            'bank_transfer_details' => RichText::toHtml($store->bank_transfer_details),
            'checkout_fields'  => $store->checkoutFields(),
            'pages'            => collect($store->filledPages())
                ->map(fn ($p, $key) => ['key' => $key, 'title' => $p['title'], 'body_html' => $p['body']])
                ->values(),
            'sections'         => $store->resolvedSections(),
            'contact_page'     => $store->resolvedContactPage(),
            'slides'           => $open
                ? $this->slides->list($store->business_id, true)->map(fn ($s) => $this->slides->format($s))->values()
                : [],
        ];
    }

    /** Everything on sale online: products (with variants), categories and brands. Empty while the store is offline. */
    public function catalog(Store $store): array
    {
        $data = $this->storefront->pageData($store);

        return [
            'products'   => collect($data['products'])->values(),
            'categories' => collect($data['categories'])->values(),
            'brands'     => collect($data['brands'])->values(),
        ];
    }
}
