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
            $vData  = $p?->has_variants ? $this->variantData($l) : null;
            if ($p?->has_variants && ! $vData['variants']) {
                return null; // no variant to sell: keep it off the website
            }
            $images = collect([$main])
                ->merge(($p?->productImages ?? collect())->map(fn ($i) => $i->file?->publicUrl()))
                ->merge($vData ? collect($vData['variants'])->pluck('image_url') : [])
                ->filter()->unique()->take(12)->values();
            $brand  = $p?->brands?->first();

            if ($vData) {
                $prices  = collect($vData['variants'])->pluck('price');
                $compare = $l->compare_at_price !== null && (float) $l->compare_at_price > $prices->min() ? (float) $l->compare_at_price : null;

                return $this->baseProduct($l, $p, $activeParents, $main, $images, $brand) + [
                    'price'            => (float) $prices->min(),
                    'price_max'        => (float) $prices->max(),
                    'compare_at_price' => $compare,
                    'in_stock'         => collect($vData['variants'])->contains('in_stock', true),
                    'options'          => $vData['options'],
                    'variants'         => $vData['variants'],
                ];
            }

            return $this->baseProduct($l, $p, $activeParents, $main, $images, $brand) + [
                'price'            => $l->price(),
                'compare_at_price' => $l->compare_at_price !== null ? (float) $l->compare_at_price : null,
                'in_stock'         => (float) ($p?->stock_quantity ?? 0) > 0,
            ];
        })->filter()->values();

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

    /** Fields every storefront product has, whether or not it has variants. */
    private function baseProduct($l, $p, $activeParents, $main, $images, $brand): array
    {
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
            'is_featured'      => $l->is_featured,
        ];
    }

    /**
     * Options and variants of a main product's listing, for the product page pickers.
     * options:  [{id, name, values: [{id, name, image}]}] in the product's attribute order
     *           (a value's image is its first variant's photo, e.g. the Blue photo for "Blue").
     * variants: [{id, label, values: {attrId: valueId}, price, compare_at_price, in_stock, sku, image_url}]
     */
    private function variantData($l): array
    {
        $p        = $l->product;
        $variants = $l->sellableVariants();
        $order    = array_map('intval', (array) ($p->variant_attribute_ids ?? []));

        $attrs = [];
        foreach ($variants as $v) {
            foreach ($v->variantValues as $vv) {
                $aid = (int) $vv->product_attribute_id;
                $val = $vv->value;
                if (! $val) {
                    continue;
                }
                $attrs[$aid] ??= ['id' => $aid, 'name' => $vv->attribute?->name ?: 'Option', 'sort' => $vv->attribute?->sort_order ?? 0, 'values' => []];
                $attrs[$aid]['values'][$val->id] ??= ['id' => (int) $val->id, 'name' => $val->name, 'sort' => (int) $val->sort_order, 'image' => null];
                if (! $attrs[$aid]['values'][$val->id]['image']) {
                    $attrs[$aid]['values'][$val->id]['image'] = $v->imageUrl();
                }
            }
        }
        // The product's own attribute order (Color then Size), unknown ones last.
        uasort($attrs, function ($a, $b) use ($order) {
            $ia = array_search($a['id'], $order, true);
            $ib = array_search($b['id'], $order, true);

            return [$ia === false ? 99 : $ia, $a['sort'], $a['id']] <=> [$ib === false ? 99 : $ib, $b['sort'], $b['id']];
        });
        $options = array_values(array_map(function ($a) {
            $vals = array_values($a['values']);
            usort($vals, fn ($x, $y) => [$x['sort'], $x['id']] <=> [$y['sort'], $y['id']]);
            // Photos as swatches only where they tell the values apart (not one photo for all sizes).
            $distinct = count(array_unique(array_filter(array_column($vals, 'image'))));

            return [
                'id'     => $a['id'],
                'name'   => $a['name'],
                'values' => array_map(fn ($v) => ['id' => $v['id'], 'name' => $v['name'], 'image' => $distinct > 1 ? $v['image'] : null], $vals),
            ];
        }, $attrs));

        $rows = $variants->map(function ($v) use ($l) {
            $price = $l->variantPrice($v);

            return [
                'id'               => (int) $v->id,
                'label'            => $v->variant_label ?: $v->name,
                'values'           => $v->variantValues->mapWithKeys(fn ($vv) => [(int) $vv->product_attribute_id => (int) $vv->product_attribute_value_id]),
                'price'            => $price,
                'compare_at_price' => $l->compare_at_price !== null && (float) $l->compare_at_price > $price ? (float) $l->compare_at_price : null,
                'in_stock'         => (float) $v->stock_quantity > 0,
                'sku'              => $v->sku ?: null,
                'image_url'        => $v->imageUrl(),
            ];
        })->values()->all();

        return ['options' => $options, 'variants' => $rows];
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
        // A variant line (Blue / M) without its own photo shows its main product's photo.
        $images     = $productIds->isEmpty() ? collect() : Product::with(['imageFile', 'parent.imageFile'])->whereIn('id', $productIds)->get()
            ->mapWithKeys(fn ($p) => [$p->id => $p->imageUrl() ?: $p->parent?->imageUrl()]);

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
