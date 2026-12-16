<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Ecommerce\Models\Listing;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductCategory;

class ListingService
{
    public function list(Business $business, array $filters = []): Collection
    {
        $search   = trim((string) ($filters['search'] ?? ''));
        $state    = (string) ($filters['state'] ?? '');
        $category = (int) ($filters['category_id'] ?? 0);

        return Listing::query()
            ->where('ecom_listings.business_id', $business->id)
            ->with(['product.imageFile', 'product.variants.imageFile', 'product.categories' => $this->activeCats()])
            ->when($category > 0, fn ($q) => $q->whereHas('product', fn ($p) => $this->whereInCategory($p, $business, $category)))
            ->when($state === 'published', fn ($q) => $q->where('is_published', true))
            ->when($state === 'hidden', fn ($q) => $q->where('is_published', false))
            ->when($state === 'featured', fn ($q) => $q->where('is_featured', true))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('title', 'like', "%{$search}%")
                      ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Catalog products not yet on the store — for the "Add products" picker.
     * With a category the cap is raised so a whole category can be published at once.
     * Variant rows are not offered on their own: their main product is, with its variants
     * listed under it (searching a variant's name or SKU finds the main product).
     */
    public function candidates(Business $business, string $search = '', int $categoryId = 0, int $limit = 50): Collection
    {
        $listed = Listing::where('business_id', $business->id)->select('product_id');

        // Main products whose variant matches, found in one pass. A whereHas('variants') here
        // ran a correlated subquery per product and took ~10s on a 5k-product catalog.
        $viaVariant = $search === '' ? [] : Product::query()
            ->where('business_id', $business->id)
            ->whereNotNull('parent_product_id')
            ->where(fn ($v) => $v->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
            ->distinct()
            ->limit(1000)
            ->pluck('parent_product_id')
            ->all();

        return Product::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->whereNull('parent_product_id')
            ->whereNotIn('id', $listed)
            ->when($categoryId > 0, fn ($q) => $this->whereInCategory($q, $business, $categoryId))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->when($viaVariant, fn ($x) => $x->orWhereIn('id', $viaVariant))))
            ->with(['imageFile', 'variants' => fn ($v) => $v->where('is_active', true)->with('imageFile'), 'categories' => $this->activeCats()])
            ->orderBy('name')
            ->limit($categoryId > 0 ? max($limit, 500) : $limit)
            ->get();
    }

    /** A category plus its direct subcategories (categories are two levels deep). */
    public function categoryWithChildren(Business $business, int $categoryId): array
    {
        return ProductCategory::where('business_id', $business->id)
            ->where(fn ($q) => $q->where('id', $categoryId)->orWhere('parent_id', $categoryId))
            ->pluck('id')->all();
    }

    /** Eager-load constraint: only active categories, light columns. */
    private function activeCats(): \Closure
    {
        return fn ($c) => $c->where('product_categories.is_active', true)
            ->select('product_categories.id', 'product_categories.name', 'product_categories.parent_id');
    }

    private function whereInCategory($productQuery, Business $business, int $categoryId)
    {
        $ids = $this->categoryWithChildren($business, $categoryId) ?: [0];

        return $productQuery->whereHas('categories', fn ($c) => $c->whereIn('product_categories.id', $ids));
    }

    /**
     * The catalog's categories (read live from Inventory, never copied), each with how many
     * products are on the website and how many active products are not yet added.
     */
    public function categories(Business $business): Collection
    {
        $cats = ProductCategory::where('business_id', $business->id)
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'parent_id']);

        $listed = Listing::where('business_id', $business->id)->pluck('product_id')->flip();

        $pivot = DB::table('product_product_category as pc')
            ->join('products as p', 'p.id', '=', 'pc.product_id')
            ->where('p.business_id', $business->id)
            ->where('p.is_active', true)
            ->whereIn('pc.product_category_id', $cats->pluck('id'))
            ->get(['pc.product_category_id as cid', 'pc.product_id as pid'])
            ->groupBy('cid');

        $byId    = $cats->keyBy('id');
        $members = [];
        foreach ($cats as $c) {
            $members[$c->id] = collect($pivot->get($c->id, []))->pluck('pid')->all();
        }
        // A parent's count includes its subcategories' products.
        foreach ($cats as $c) {
            if ($c->parent_id && isset($members[$c->parent_id])) {
                $members[$c->parent_id] = array_merge($members[$c->parent_id], $members[$c->id]);
            }
        }

        // Parents first, each followed by its subcategories; orphans (inactive parent) last.
        $ordered = $cats->whereNull('parent_id')
            ->flatMap(fn ($p) => collect([$p])->merge($cats->where('parent_id', $p->id)))
            ->merge($cats->filter(fn ($c) => $c->parent_id && ! $byId->has($c->parent_id)));

        return $ordered->map(function ($c) use ($members, $listed, $byId) {
            $ids    = array_unique($members[$c->id]);
            $online = count(array_filter($ids, fn ($id) => $listed->has($id)));

            return [
                'id'          => $c->id,
                'name'        => $c->name,
                'parent_id'   => $c->parent_id,
                'parent_name' => $c->parent_id ? $byId->get($c->parent_id)?->name : null,
                'online'      => $online,
                'not_online'  => count($ids) - $online,
            ];
        })->values();
    }

    /** Categories on a product as [{id, name, parent_id}]. */
    public function categoryList(?Product $p): array
    {
        return $p
            ? $p->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'parent_id' => $c->parent_id])->values()->all()
            : [];
    }

    /**
     * @param int[] $productIds
     * @param array<int|string, int[]> $variantIds main product id => the variant ids to sell
     *        (left out = every active variant, also ones added later)
     */
    public function publish(Business $business, array $productIds, array $variantIds = []): int
    {
        $valid = Product::where('business_id', $business->id)->whereIn('id', $productIds)
            ->with(['variants' => fn ($v) => $v->where('is_active', true)->select('id', 'parent_product_id')])
            ->get(['id', 'has_variants']);
        $next  = (int) Listing::where('business_id', $business->id)->max('sort_order');
        $added = 0;

        foreach ($valid as $product) {
            $productId = $product->id;
            $pick      = null;
            if ($product->has_variants && isset($variantIds[$productId]) && is_array($variantIds[$productId])) {
                $active = $product->variants->pluck('id')->map(fn ($id) => (int) $id)->all();
                $chosen = array_values(array_intersect($active, array_map('intval', $variantIds[$productId])));
                if ($chosen === []) {
                    continue; // nothing of this product to sell
                }
                // Every variant picked = "all", so a size added later shows up too.
                $pick = count($chosen) === count($active) ? null : $chosen;
            }
            $listing = Listing::firstOrCreate(
                ['business_id' => $business->id, 'product_id' => $productId],
                ['is_published' => true, 'sort_order' => ++$next, 'variant_ids' => $pick],
            );
            if ($listing->wasRecentlyCreated) {
                $added++;
            }
        }

        return $added;
    }

    public function update(Listing $listing, array $data): Listing
    {
        // Variants to sell (main products only): null = all, also ones added later.
        if (array_key_exists('variant_ids', $data)) {
            $data['variant_ids'] = $this->cleanVariantIds($listing, $data['variant_ids']);
        }
        $listing->fill($data)->save();

        return $listing->fresh(['product.imageFile', 'product.variants.imageFile', 'product.categories' => $this->activeCats()]);
    }

    /**
     * The variant ids a main product's listing may sell: only its own active variants.
     * Every one of them ticked is stored as null (= all, so a size added later shows too).
     */
    private function cleanVariantIds(Listing $listing, $ids): ?array
    {
        $product = $listing->product;
        if ($ids === null || ! $product?->has_variants) {
            return null;
        }
        $active = $product->variants()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $chosen = array_values(array_intersect($active, array_map('intval', (array) $ids)));
        if ($chosen === []) {
            throw ValidationException::withMessages(['variant_ids' => 'Keep at least one variant on the website, or hide the product instead.']);
        }

        return count($chosen) === count($active) ? null : $chosen;
    }

    /**
     * Apply one action to many listings of a business at once (the desktop list's bulk bar).
     * Returns how many listings were changed or removed.
     */
    public function bulk(Business $business, array $ids, string $action): int
    {
        $query = Listing::where('business_id', $business->id)->whereIn('id', $ids);

        return match ($action) {
            'publish'   => $query->update(['is_published' => true]),
            'hide'      => $query->update(['is_published' => false]),
            'feature'   => $query->update(['is_featured' => true]),
            'unfeature' => $query->update(['is_featured' => false]),
            'delete'    => $query->delete(),
        };
    }

    /** Published listings for the public storefront (active products only). */
    public function storefront(Business $business, string $search = ''): Collection
    {
        return Listing::query()
            ->where('business_id', $business->id)
            ->where('is_published', true)
            ->whereHas('product', fn ($p) => $p->where('is_active', true))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(fn ($w) => $w->where('title', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%")));
            })
            ->with([
                'product.imageFile',
                'product.productImages.file',
                'product.variants.imageFile',
                'product.variants.variantValues.attribute',
                'product.variants.variantValues.value',
                'product.brands' => fn ($b) => $b->where('product_brands.is_active', true)->select('product_brands.id', 'product_brands.name'),
                'product.categories' => $this->activeCats(),
            ])
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();
    }

    /** Active variants of a main product's listing, each marked if it is sold on the website. */
    private function variantRows(Listing $l): array
    {
        $on = $l->sellableVariants()->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $l->product->variants->where('is_active', true)->map(fn ($v) => [
            'id'             => (int) $v->id,
            'label'          => $v->variant_label ?: $v->name,
            'sku'            => $v->sku,
            'unit_price'     => (float) $v->unit_price,
            'stock_quantity' => (float) $v->stock_quantity,
            'image_url'      => $v->imageUrl(),
            'on'             => in_array((int) $v->id, $on, true),
        ])->values()->all();
    }

    public function format(Listing $l): array
    {
        $p = $l->product;

        return [
            'id'               => $l->id,
            'product_id'       => $l->product_id,
            'title'            => $l->displayTitle(),
            'custom_title'     => $l->title,
            'description'      => $l->description,
            'product_name'     => $p?->name,
            'sku'              => $p?->sku,
            'categories'       => $this->categoryList($p),
            'image_url'        => $p?->imageUrl(),
            'base_price'       => (float) ($p?->unit_price ?? 0),
            'online_price'     => $l->online_price !== null ? (float) $l->online_price : null,
            'compare_at_price' => $l->compare_at_price !== null ? (float) $l->compare_at_price : null,
            'price'            => $l->price(),
            'stock_quantity'   => (float) ($p?->stock_quantity ?? 0),
            'product_active'   => (bool) ($p?->is_active ?? false),
            // A main product sells its variants on one page: how many of them are on the website.
            'has_variants'     => (bool) ($p?->has_variants ?? false),
            'variants_online'  => $p?->has_variants ? $l->sellableVariants()->count() : null,
            'variants_total'   => $p?->has_variants ? $p->variants->where('is_active', true)->count() : null,
            // All = every variant, also ones added later (variant_ids null)
            'variants_all'     => $p?->has_variants ? $l->variant_ids === null : null,
            'variants'         => $p?->has_variants ? $this->variantRows($l) : [],
            'is_published'     => $l->is_published,
            'is_featured'      => $l->is_featured,
            'sort_order'       => $l->sort_order,
        ];
    }
}
