<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\OrderItem;
use Modules\Ecommerce\Models\PaymentGateway;
use Modules\Ecommerce\Models\Store;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductCategory;

/**
 * Everything the public storefront view needs. Used by the live store (/shop/{slug})
 * and by the desktop Website Design preview, which renders an unsaved design.
 */
class StorefrontService
{
    public const OFFLINE_LABELS = ['cod' => 'Cash on delivery', 'bank_transfer' => 'Bank transfer'];

    public function __construct(
        private readonly ListingService $listings,
        private readonly OrderService   $orders,
        private readonly SlideService   $slides,
    ) {}

    /** View data for ecommerce::storefront. $showContent renders products even while the store is offline (preview). */
    public function pageData(Store $store, bool $showContent = false): array
    {
        $open     = $store->is_published || $showContent;
        $listings = $open ? $this->listings->storefront($store->business) : collect();
        [$categories, $activeParents] = $this->categoriesOf($listings);

        $products = $listings->map(function ($l) use ($activeParents) {
            $p      = $l->product;
            $main   = $p?->imageUrl();
            $images = collect([$main])
                ->merge(($p?->productImages ?? collect())->map(fn ($i) => $i->file?->publicUrl()))
                ->filter()->unique()->take(8)->values();
            $brand  = $p?->brands?->first();

            return [
                'id'               => $l->id,
                'category_ids'     => ($p?->categories ?? collect())
                    ->flatMap(fn ($c) => array_filter([$c->id, $activeParents->has($c->parent_id) ? $c->parent_id : null]))
                    ->unique()->values(),
                'title'            => $l->displayTitle(),
                'description'      => $l->displayDescription(),
                'image_url'        => $main ?: $images->first(),
                'images'           => $images,
                'brand'            => $brand ? ['id' => $brand->id, 'name' => $brand->name] : null,
                'sku'              => $p?->sku ?: null,
                'warranty'         => $p?->has_warranty ? ($p->warranty_duration ?: 'Included') : null,
                'price'            => $l->price(),
                'compare_at_price' => $l->compare_at_price !== null ? (float) $l->compare_at_price : null,
                'is_featured'      => $l->is_featured,
                'in_stock'         => (float) ($p?->stock_quantity ?? 0) > 0,
            ];
        })->values();

        // Brands of the products on sale online, for the "Shop by brand" section and the shop filters.
        $brands = $products->pluck('brand')->filter()->unique('id')->sortBy('name')->values();

        return [
            'store'      => $store,
            'template'   => $store->templateKey(),
            'layout'     => $store->resolvedLayout(),
            'products'   => $products,
            'categories' => $categories,
            'brands'     => $brands,
            'slides'     => $open ? $this->slides->list($store->business_id, true) : collect(),
            'payMethods' => $this->paymentOptions($store),
            'sections'   => $store->resolvedSections(),
            'pages'      => $store->filledPages(),
            'chatbot'    => $store->resolvedChatbot(),
            'contactPage' => $store->resolvedContactPage(),
        ];
    }

    /**
     * Categories shown on the website: every active category on a published product, plus the
     * active parents of those (a parent also matches its subcategories' products). Read live from
     * the catalog, so Inventory edits show here. Returns [list of {id, name, parent_id}, active parent ids flipped].
     */
    private function categoriesOf($listings): array
    {
        $catRows   = $listings->flatMap(fn ($l) => $l->product?->categories ?? [])->unique('id');
        $parentIds = $catRows->pluck('parent_id')->filter()->unique();
        $parents   = $parentIds->isEmpty() ? collect() : ProductCategory::whereIn('id', $parentIds)
            ->where('is_active', true)->get(['id', 'name', 'parent_id', 'sort_order']);
        $categories = $catRows->merge($parents)->unique('id')
            ->sortBy(fn ($c) => [$c->parent_id ? 1 : 0, $c->name])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'parent_id' => $c->parent_id])
            ->values();

        return [$categories, $parents->pluck('id')->flip()];
    }

    /** Categories a "Category products" homepage section can show (desktop Website Design picker). */
    public function categoryOptions(Store $store): array
    {
        return $this->categoriesOf($this->listings->storefront($store->business))[0]->all();
    }

    /**
     * The storefront page with an unsaved design (template, layout, theme_color, sections) applied
     * to a copy of the store. Nothing is saved. Shown as if the store were live, so an offline
     * store can be designed before it opens.
     */
    public function previewHtml(Store $store, array $design): string
    {
        $draft = $this->applyDesign($store, $design);

        return view('ecommerce::storefront', $this->pageData($draft, true) + ['preview' => true])->render();
    }

    /** View data for ecommerce::order (the order confirmation / thank-you page). */
    public function orderPageData(Store $store, Order $order, bool $cancelled = false, bool $preview = false): array
    {
        $productIds = $order->items->pluck('product_id')->filter()->unique();
        $images     = $productIds->isEmpty() ? collect() : Product::with('imageFile')->whereIn('id', $productIds)->get()
            ->mapWithKeys(fn ($p) => [$p->id => $p->imageUrl()]);

        $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 3), '0'), '.');
        $waText = "Hi {$store->name}, about my order {$order->order_no} (total " . trim(($store->currency ?: '') . ' ' . number_format((float) $order->total, 2)) . ").\n"
            . $order->items->map(fn ($i) => $qty($i->quantity) . ' x ' . $i->name)->implode("\n");

        return [
            'store'       => $store,
            'template'    => $store->templateKey(),
            'layout'      => $store->resolvedLayout(),
            'order'       => $order,
            'images'      => $images,
            'cancelled'   => $cancelled,
            'preview'     => $preview,
            'methodLabel' => $this->methodLabel($order->payment_method),
            'waLink'      => $store->whatsappLink($waText),
        ];
    }

    /**
     * The order confirmation page with an unsaved design, filled with a sample order made from the
     * store's own online products (nothing is saved). Shown in the desktop builder preview.
     */
    public function previewOrderHtml(Store $store, array $design): string
    {
        $draft = $this->applyDesign($store, $design);

        $picked = $this->listings->storefront($store->business)->take(3)->values();
        $order  = new Order([
            'order_no'         => 'WEB-000123',
            'customer_name'    => 'Nimal Perera',
            'customer_phone'   => '0771234567',
            'shipping_address' => '12 Temple Road',
            'shipping_city'    => $store->shop_town ?: 'Colombo',
            'status'           => 'confirmed',
            'payment_method'   => 'cod',
            'payment_status'   => 'unpaid',
            'placed_at'        => now(),
        ]);
        $items = $picked->isEmpty()
            ? collect([new OrderItem(['name' => 'Sample product', 'unit_price' => 2500, 'quantity' => 2, 'line_total' => 5000])])
            : $picked->map(fn ($l, $i) => new OrderItem([
                'product_id' => $l->product_id,
                'name'       => $l->displayTitle(),
                'unit_price' => $l->price(),
                'quantity'   => $i + 1,
                'line_total' => $l->price() * ($i + 1),
            ]));
        $subtotal = (float) $items->sum('line_total');
        $order->subtotal     = $subtotal;
        $order->shipping_fee = (float) ($store->shipping_flat_rate ?? 0);
        $order->total        = $subtotal + (float) $order->shipping_fee;
        $order->setRelation('items', $items);

        return view('ecommerce::order', $this->orderPageData($draft, $order, false, true))->render();
    }

    /** A copy of the store with an unsaved design (template, layout, theme_color, sections) applied. */
    private function applyDesign(Store $store, array $design): Store
    {
        $draft = clone $store;
        if (array_key_exists('template', $design)) {
            $draft->template = $design['template'];
        }
        if (! empty($design['theme_color'])) {
            $draft->theme_color = $design['theme_color'];
        }
        if (array_key_exists('layout', $design)) {
            $draft->layout = array_merge($store->resolvedLayout(), (array) $design['layout']);
        }
        if (array_key_exists('sections', $design)) {
            $draft->sections = Store::normalizeSections((array) $design['sections']);
        }
        if (array_key_exists('chatbot', $design)) {
            $draft->chatbot = Store::normalizeChatbot((array) $design['chatbot']);
        }
        if (array_key_exists('contact_page', $design)) {
            $draft->contact_page = Store::normalizeContactPage((array) $design['contact_page']);
        }
        $draft->is_published = true;

        return $draft;
    }

    /** @return array<int, array{key:string,label:string,online:bool}> */
    public function paymentOptions(Store $store): array
    {
        return collect($this->orders->allowedMethods($store))->map(fn ($k) => [
            'key'    => $k,
            'label'  => self::OFFLINE_LABELS[$k] ?? ('Pay online - ' . PaymentGateway::CATALOG[$k]['name']),
            'online' => isset(PaymentGateway::CATALOG[$k]),
        ])->values()->all();
    }

    /** Display name of an order's payment method. */
    public function methodLabel(string $method): string
    {
        return self::OFFLINE_LABELS[$method] ?? (PaymentGateway::CATALOG[$method]['name'] ?? $method);
    }
}
