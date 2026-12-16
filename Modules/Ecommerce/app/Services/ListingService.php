<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
            ->with(['product.imageFile', 'product.categories' => $this->activeCats()])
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
     */
    public function candidates(Business $business, string $search = '', int $categoryId = 0, int $limit = 50): Collection
    {
        $listed = Listing::where('business_id', $business->id)->pluck('product_id');

        return Product::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->whereNotIn('id', $listed)
            ->when($categoryId > 0, fn ($q) => $this->whereInCategory($q, $business, $categoryId))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")))
            ->with(['imageFile', 'categories' => $this->activeCats()])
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

    /** @param int[] $productIds */
    public function publish(Business $business, array $productIds): int
    {
        $valid = Product::where('business_id', $business->id)->whereIn('id', $productIds)->pluck('id');
        $next  = (int) Listing::where('business_id', $business->id)->max('sort_order');
        $added = 0;

        foreach ($valid as $productId) {
            $listing = Listing::firstOrCreate(
                ['business_id' => $business->id, 'product_id' => $productId],
                ['is_published' => true, 'sort_order' => ++$next],
            );
            if ($listing->wasRecentlyCreated) {
                $added++;
            }
        }

        return $added;
    }

    public function update(Listing $listing, array $data): Listing
    {
        $listing->fill($data)->save();

        return $listing->fresh(['product.imageFile', 'product.categories' => $this->activeCats()]);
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
                'product.brands' => fn ($b) => $b->where('product_brands.is_active', true)->select('product_brands.id', 'product_brands.name'),
                'product.categories' => $this->activeCats(),
            ])
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();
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
            'is_published'     => $l->is_published,
            'is_featured'      => $l->is_featured,
            'sort_order'       => $l->sort_order,
        ];
    }
}
