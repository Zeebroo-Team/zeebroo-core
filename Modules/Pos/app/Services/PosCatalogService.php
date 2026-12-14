<?php

namespace Modules\Pos\Services;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;
use Modules\Service\Models\ServiceItem;
use Modules\Product\Models\ProductCategory;
use Modules\Product\Models\ProductDiscount;
use Modules\Product\Models\ProductSellingUnit;
use Modules\Product\Models\ProductStockLayer;
use Modules\Product\Services\ProductDiscountService;
use Modules\Product\Services\ProductPricingCandidatesService;
use Modules\Product\Services\ProductStockLayerService;
use Modules\Product\Services\ProductVariantService;
use Modules\Product\Services\SaleCampaignService;
use Modules\Product\Support\CampaignDiscountCandidate;
use Modules\Product\Support\PricingCandidates;

class PosCatalogService
{
    /** Variants listed as normal products, main products hidden (default, older apps). */
    public const VARIANTS_FLAT = 'flat';

    /** Main products only; variants are chosen in a popup (desktop app). */
    public const VARIANTS_GROUP = 'group';

    /** Stock of a row in grouped mode: a main product counts its active variants. */
    private const GROUPED_STOCK_SQL = '(CASE WHEN products.has_variants = 1 THEN COALESCE((SELECT SUM(vc.stock_quantity) FROM products vc WHERE vc.parent_product_id = products.id AND vc.is_active = 1), 0) ELSE products.stock_quantity END)';

    public function __construct(
        private readonly ProductStockLayerService $stockLayers,
        private readonly ProductDiscountService $discountService,
        private readonly SaleCampaignService $campaignService,
        private readonly ProductVariantService $variantService,
        private readonly ProductPricingCandidatesService $pricing,
    ) {
    }

    /**
     * @return EloquentCollection<int, Product>
     */
    public function sellableProducts(Business $business, ?string $search = null, ?int $categoryId = null): EloquentCollection
    {
        $query = $business->products()
            ->where('is_active', true)
            ->where('is_bundle', false)
            ->where('has_variants', false) // main products hold no stock; their variants are listed
            ->with(['productUnit', 'imageFile', 'categories'])
            ->orderBy('name');

        if ($categoryId !== null && $categoryId > 0) {
            $query->whereHas('categories', fn ($builder) => $builder->whereKey($categoryId));
        }

        $term = trim((string) $search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function ($builder) use ($like) {
                $builder->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhereHas('stockLayers', fn ($l) => $l->where('batch_sku', 'like', $like));
            });
        }

        return $query->get();
    }

    /**
     * @return Collection<int, ProductCategory>
     */
    public function posCategories(
        Business $business,
        ?int $branchId = null,
        bool $branchProductSeparate = false,
    ): Collection {
        return $business->productCategories()
            ->where('is_active', true)
            ->whereHas('products', fn ($query) => $query
                ->where('is_active', true)
                ->where('is_bundle', false)
                ->when(
                    $branchProductSeparate && $branchId !== null,
                    fn ($q) => $q->where('branch_id', $branchId),
                ))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, per_page: int, total: int}}
     */
    public function productCardsForPos(
        Business $business,
        ?string $search = null,
        ?int $categoryId = null,
        int $page = 1,
        int $perPage = 40,
        ?int $branchId = null,
        bool $branchProductSeparate = false,
        bool $branchStockSeparate = false,
        ?string $stockStatus = null,
        ?int $brandId = null,
        string $sort = 'name_asc',
        bool $recentSales = false,
        bool $discountOnly = false,
        bool $rentalOnly = false,
        bool $dynamicOnly = false,
        string $variantMode = self::VARIANTS_FLAT,
        ?int $parentId = null,
    ): array {
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $grouped = $variantMode === self::VARIANTS_GROUP && $parentId === null;

        $query = $business->products()
            ->where('is_active', true)
            ->where('is_bundle', false)
            ->with(['productUnit', 'imageFile', 'categories', 'parent.imageFile']);

        // Product variants:
        //  - parent filter: the variants of one main product (POS variant picker)
        //  - grouped (new desktop app): main products only, variants are picked in a popup
        //  - flat (default, what older apps get): variants listed as normal products,
        //    main products hidden (they never hold stock). Identical to before for
        //    every product that has no variants.
        if ($parentId !== null) {
            $query->where('parent_product_id', $parentId);
        } elseif ($grouped) {
            $query->whereNull('parent_product_id');
        } else {
            $query->where('has_variants', false);
        }

        // Stock of a main product is the stock of its active variants
        $stockExpr = $grouped ? self::GROUPED_STOCK_SQL : 'products.stock_quantity';

        // Sort
        if ($sort === 'recent_sales') {
            $soldMatch = $grouped
                ? '(psi.product_id = products.id OR psi.product_id IN (SELECT c.id FROM products c WHERE c.parent_product_id = products.id))'
                : 'psi.product_id = products.id';
            $query->selectRaw('products.*, (
                SELECT MAX(ps.sold_at)
                FROM pos_sale_items psi
                INNER JOIN pos_sales ps ON ps.id = psi.pos_sale_id
                WHERE '.$soldMatch.'
                  AND ps.business_id = ?
            ) as last_sold_at', [$business->id])
                ->orderByRaw('(last_sold_at IS NULL), last_sold_at DESC, products.name ASC');
        } else {
            match ($sort) {
                'name_desc'  => $query->orderByDesc('name'),
                'price_asc'  => $query->orderBy('unit_sell_price')->orderBy('name'),
                'price_desc' => $query->orderByDesc('unit_sell_price')->orderBy('name'),
                'stock_asc'  => $query->orderByRaw($stockExpr.' ASC')->orderBy('name'),
                'stock_desc' => $query->orderByRaw($stockExpr.' DESC')->orderBy('name'),
                default      => $query->orderBy('name'),
            };
        }

        if ($branchProductSeparate && $branchId !== null) {
            $query->where(function ($q) use ($branchId) {
                $q->where('branch_id', $branchId)->orWhereNull('branch_id');
            });
        }

        if ($categoryId !== null && $categoryId > 0) {
            $query->whereHas('categories', fn ($builder) => $builder->whereKey($categoryId));
        }

        if ($brandId !== null && $brandId > 0) {
            $query->whereHas('brands', fn ($builder) => $builder->whereKey($brandId));
        }

        // Recent sales filter — only products that have been sold at least once
        if ($recentSales) {
            $businessId = $business->id;
            $query->whereExists(fn ($q) => $q
                ->selectRaw('1')
                ->from('pos_sale_items as psi')
                ->join('pos_sales as ps', 'ps.id', '=', 'psi.pos_sale_id')
                ->where(function ($m) use ($grouped) {
                    $m->whereColumn('psi.product_id', 'products.id');
                    if ($grouped) {
                        $m->orWhereIn('psi.product_id', fn ($c) => $c
                            ->select('c.id')
                            ->from('products as c')
                            ->whereColumn('c.parent_product_id', 'products.id'));
                    }
                })
                ->where('ps.business_id', $businessId)
            );
        }

        // Discount-only filter — products with an active manual discount OR
        // one applied by a currently-active sale campaign (storewide or individual).
        if ($discountOnly) {
            $campaignProductIds = $this->campaignService->activeCampaignProductIds($business);
            if ($campaignProductIds !== true) {
                $discountedProductIds = $this->discountService->activeDiscountedProductIds($business);
                $eligibleIds = array_values(array_unique(array_merge($campaignProductIds, $discountedProductIds)));
                if ($grouped) {
                    // A main product shows when it is discounted itself (id in the
                    // list) or when any of its variants is discounted
                    $query->where(fn ($q) => $q
                        ->whereIn('id', $eligibleIds ?: [0])
                        ->orWhereIn('id', Product::query()
                            ->select('parent_product_id')
                            ->whereIn('id', $eligibleIds ?: [0])
                            ->whereNotNull('parent_product_id')));
                } else {
                    // A variant also shows when its main product is discounted (the
                    // discount applies to every variant). Rows without a parent: unchanged.
                    $query->where(fn ($q) => $q
                        ->whereIn('id', $eligibleIds ?: [0])
                        ->orWhereIn('parent_product_id', $eligibleIds ?: [0]));
                }
            }
            // If true, an active storewide campaign discounts every product — no filter needed.
        }

        // Rental-only filter — the POS "Rental" mode tab
        if ($rentalOnly) {
            $query->where('is_rental', true);
        }

        // Dynamic-pricing filter — the POS "Dynamic" mode tab
        if ($dynamicOnly) {
            $query->where('is_dynamic_pricing', true);
        }

        // Stock status filter (uses the stock_quantity column directly; for a main
        // product in grouped mode, the stock of its variants)
        match ($stockStatus) {
            'in_stock'    => $query->whereRaw($stockExpr.' > 5'),
            'low_stock'   => $query->whereRaw($stockExpr.' > 0')->whereRaw($stockExpr.' <= 5'),
            'out_of_stock'=> $query->whereRaw($stockExpr.' <= 0'),
            default       => null,
        };

        // Every word must match the name, SKU or a batch SKU (barcode), in any order ("activewear 3252").
        // Grouped: a main product also matches through its variants' names / SKUs / barcodes.
        foreach (preg_split('/\s+/', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function ($builder) use ($like, $grouped, $business) {
                $builder->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhereHas('stockLayers', fn ($l) => $l->where('batch_sku', 'like', $like));
                if ($grouped) {
                    // Non-correlated "id IN (parents of matching variants)": evaluated once,
                    // instead of a whereHas('variants') EXISTS per product row, which took
                    // ~20s on a 5k-product catalog (SQLite has no parent_product_id index).
                    $builder->orWhereIn('products.id', Product::query()
                        ->select('parent_product_id')
                        ->whereNotNull('parent_product_id')
                        ->where('business_id', $business->id)
                        ->where('is_active', true)
                        ->where(fn ($m) => $m
                            ->where('name', 'like', $like)
                            ->orWhere('sku', 'like', $like)
                            ->orWhereIn('id', fn ($l) => $l
                                ->select('product_id')
                                ->from('product_stock_layers')
                                ->where('batch_sku', 'like', $like))));
                }
            });
        }

        $total    = $query->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page     = min($page, $lastPage);
        $items    = $query->skip(($page - 1) * $perPage)->take($perPage)->get();

        $productIds      = $items->pluck('id')->all();
        $activeDiscounts = $this->pricing->activeForProducts($business, $productIds);

        $parentIds = $items->filter(fn (Product $p) => $p->has_variants)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $variantSummaries = $this->variantService->parentSummaries($business, $parentIds, $branchId, $branchStockSeparate);

        return [
            'data' => $items
                ->map(fn (Product $product) => $this->productCardForProduct($product, $branchId, $branchStockSeparate, $activeDiscounts, $variantSummaries))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $page,
                'last_page'    => $lastPage,
                'per_page'     => $perPage,
                'total'        => $total,
            ],
        ];
    }

    /**
     * Products grouped by currently-active sale campaign, for the POS "Campaign"
     * filter — each group is capped at $perCampaign product cards, with
     * `product_count` carrying the true total so the UI can show "+N more".
     *
     * @return list<array{
     *     id: int, name: string, mode: string,
     *     discount_type: ?string, discount_value: ?float,
     *     product_count: int, products: list<array<string, mixed>>,
     * }>
     */
    public function productsGroupedByCampaign(
        Business $business,
        ?int $branchId = null,
        bool $branchProductSeparate = false,
        bool $branchStockSeparate = false,
        int $perCampaign = 60,
    ): array {
        $campaigns = $this->campaignService->list($business, '', 'active');
        if ($campaigns->isEmpty()) {
            return [];
        }

        $storewideProductIds = null;
        $groups = [];

        foreach ($campaigns as $campaign) {
            if ($campaign->mode === 'storewide') {
                if ($storewideProductIds === null) {
                    $query = $business->products()
                        ->where('is_active', true)
                        ->where('is_bundle', false)
                        ->where('has_variants', false);
                    if ($branchProductSeparate && $branchId !== null) {
                        $query->where(function ($q) use ($branchId) {
                            $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                        });
                    }
                    $storewideProductIds = $query->orderBy('name')
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                }
                $productIds = $storewideProductIds;
            } else {
                $productIds = $campaign->items->pluck('product_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }

            if (empty($productIds)) {
                continue;
            }

            $pageIds = array_slice($productIds, 0, $perCampaign);

            $products = $business->products()
                ->whereIn('id', $pageIds)
                ->where('is_active', true)
                ->where('is_bundle', false)
                ->with(['productUnit', 'imageFile', 'categories'])
                ->get()
                ->sortBy(fn (Product $p) => array_search((int) $p->id, $pageIds, true))
                ->values();

            $activeDiscounts = $this->pricing->activeForProducts($business, $pageIds);

            // An individual campaign item on a main product lists that one main
            // product card (the cashier picks the variant), not every variant.
            $parentIds = $products->filter(fn (Product $p) => $p->has_variants)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $variantSummaries = $this->variantService->parentSummaries($business, $parentIds, $branchId, $branchStockSeparate);

            $groups[] = [
                'id'             => (int) $campaign->id,
                'name'           => $campaign->name,
                'mode'           => $campaign->mode,
                'discount_type'  => $campaign->discount_type,
                'discount_value' => $campaign->discount_value !== null ? (float) $campaign->discount_value : null,
                'product_count'  => count($productIds),
                'products'       => $products
                    ->map(fn (Product $product) => $this->productCardForProduct($product, $branchId, $branchStockSeparate, $activeDiscounts, $variantSummaries))
                    ->values()
                    ->all(),
            ];
        }

        return $groups;
    }

    /**
     * @param  Collection|null  $activeDiscounts  Pre-loaded discount candidates (ProductDiscount rows + CampaignDiscountCandidate) for a batch; null triggers single-product fetch.
     * @param  array<int, array<string, mixed>>|null  $variantSummaries  Pre-loaded ProductVariantService::parentSummaries() for a batch.
     * @return array<string, mixed>
     */
    public function productCardForProduct(
        Product $product,
        ?int $branchId = null,
        bool $branchStockSeparate = false,
        ?Collection $activeDiscounts = null,
        ?array $variantSummaries = null,
    ): array {
        $card = $this->baseProductCard($product, $branchId, $branchStockSeparate, $activeDiscounts);

        // Product variants - extra keys only; cards of normal products keep their shape.
        $card['parent_product_id'] = $product->parent_product_id !== null ? (int) $product->parent_product_id : null;
        $card['variant_label'] = $product->variant_label;
        $card['has_variants'] = (bool) $product->has_variants;

        if ($card['image_url'] === null && $product->parent_product_id !== null) {
            $card['image_url'] = $product->parent?->imageUrl();
        }

        if ($product->has_variants) {
            $summary = $variantSummaries[(int) $product->id]
                ?? ($this->variantService->parentSummaries($product->business, [(int) $product->id], $branchId, $branchStockSeparate)[(int) $product->id] ?? null);

            $card['variant_count'] = (int) ($summary['variant_count'] ?? 0);
            $card['stock_quantity'] = (float) ($summary['stock_quantity'] ?? 0);
            $card['price_min'] = $summary['price_min'] ?? null;
            $card['price_max'] = $summary['price_max'] ?? null;
            $card['unit_sell_price'] = $summary['price_min'] ?? $card['unit_sell_price'];

            // A discount on the main product applies to every variant: show it
            // on the lowest variant price ("from" price), like the variants get it.
            if ($card['discount'] !== null && $card['unit_sell_price'] !== null) {
                $raw = (float) $card['unit_sell_price'];
                $off = $card['discount']['type'] === 'percentage'
                    ? round($raw * ((float) $card['discount']['value'] / 100), 2)
                    : min((float) $card['discount']['value'], $raw);
                $final = round(max(0.0, $raw - $off), 2);
                $card['discount']['amount'] = round($off, 2);
                $card['discount']['final_price'] = $final;
                $card['discounted_sell_price'] = $final;
            }

            $card['requires_variant_pick'] = true;
            $card['requires_layer_pick'] = false;
            $card['has_multiple_prices'] = false;
        }

        return $card;
    }

    /**
     * @return array<string, mixed>
     */
    private function baseProductCard(
        Product $product,
        ?int $branchId,
        bool $branchStockSeparate,
        ?Collection $activeDiscounts,
    ): array {
        $product->loadMissing(['productUnit', 'imageFile', 'categories', 'business', 'sellingUnits']);
        $layers = $this->sellableLayersForProduct($product, $branchId, $branchStockSeparate);
        $meta = $this->posMetaForProduct($product, $branchId, $branchStockSeparate);
        $defaultLayer = $layers[0] ?? null;
        $sellPrices = array_values(array_unique(array_map(
            static fn (array $layer) => number_format((float) $layer['unit_sell_price'], 2, '.', ''),
            $layers,
        )));

        // Resolve discounts — use pre-loaded batch or fetch for this single product
        if ($activeDiscounts === null) {
            $product->loadMissing('business');
            $activeDiscounts = $this->pricing->activeForProducts($product->business, [$product->id]);
        }

        $productDiscounts = $activeDiscounts->where('product_id', $product->id);

        // Base price with discount applied
        $rawUnitSellPrice = $defaultLayer['unit_sell_price'] ?? $meta['unit_sell_price'];
        $discountData     = null;
        $discountedSellPrice = $rawUnitSellPrice;

        $baseCandidates = $productDiscounts->where('product_selling_unit_id', null);
        $baseDiscount   = $rawUnitSellPrice !== null
            ? PricingCandidates::pickBest($baseCandidates, (float) $rawUnitSellPrice)
            : $baseCandidates->first();
        $suCandidatesById = $productDiscounts
            ->filter(fn ($d) => $d->product_selling_unit_id !== null)
            ->groupBy('product_selling_unit_id');

        if ($baseDiscount !== null && $rawUnitSellPrice !== null) {
            $rawPrice = (float) $rawUnitSellPrice;
            $amount = $baseDiscount->discount_type === 'percentage'
                ? round($rawPrice * ((float) $baseDiscount->discount_value / 100), 2)
                : min((float) $baseDiscount->discount_value, $rawPrice);
            $finalPrice          = max(0.0, $rawPrice - $amount);
            $discountedSellPrice = $finalPrice;
            $discountData = [
                'name'        => $baseDiscount->name,
                'type'        => $baseDiscount->discount_type,
                'value'       => (float) $baseDiscount->discount_value,
                'amount'      => round($amount, 2),
                'final_price' => round($finalPrice, 2),
                'campaign_id' => $baseDiscount instanceof CampaignDiscountCandidate ? $baseDiscount->campaign_id : null,
            ];

            // Apply the discount to every layer's sell price so the JS cart always
            // reads the discounted price — layer prices take precedence over data-unit-price.
            $discountType  = $baseDiscount->discount_type;
            $discountValue = (float) $baseDiscount->discount_value;
            $layers = array_map(static function (array $layer) use ($discountType, $discountValue): array {
                $raw = (float) $layer['unit_sell_price'];
                $off = $discountType === 'percentage'
                    ? round($raw * ($discountValue / 100), 2)
                    : min($discountValue, $raw);
                $layer['unit_sell_price'] = round(max(0.0, $raw - $off), 2);
                return $layer;
            }, $layers);

            // Recompute sell-price uniqueness after discount
            $sellPrices = array_values(array_unique(array_map(
                static fn (array $layer) => number_format((float) $layer['unit_sell_price'], 2, '.', ''),
                $layers,
            )));
        }

        return [
            'id' => (int) $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->productUnit?->name ?: $product->unit,
            'image_url' => $product->imageUrl(),
            'unit_sell_price' => $rawUnitSellPrice,
            'discounted_sell_price' => $discountData !== null ? round((float) $discountedSellPrice, 2) : null,
            'discount' => $discountData,
            'stock_quantity' => $meta['stock_quantity'],
            'has_layers' => $layers !== [],
            'layer_count' => count($layers),
            'requires_layer_pick' => count($layers) > 1 && count($sellPrices) > 1,
            'has_multiple_prices' => count($sellPrices) > 1,
            'layers' => $layers,
            'selling_units' => $this->sellingUnitsForProduct($product, $suCandidatesById),
            'category_ids' => $product->categories->pluck('id')->map(fn ($id) => (int) $id)->all(),
            // Feature flags
            'wholesale_price'    => $product->wholesale_price !== null ? (float) $product->wholesale_price : null,
            'has_warranty'       => (bool) $product->has_warranty,
            'warranty_duration'  => $product->warranty_duration,
            'track_expiry'       => (bool) $product->track_expiry,
            'courier_delivery'   => (bool) $product->courier_delivery,
            'loyalty_redeemable' => (bool) $product->loyalty_redeemable,
            ...app(\Modules\Product\Services\ProductLoyaltyPricingService::class)->toArray($product),
            'is_subscription'              => (bool) $product->is_subscription,
            'subscription_recurring_period' => $product->subscription_recurring_period,
            'subscription_free_trial'      => (bool) $product->subscription_free_trial,
            'is_rental'                    => (bool) $product->is_rental,
            'rental_daily_rate'            => $product->rental_daily_rate !== null ? (float) $product->rental_daily_rate : null,
            'rental_max_days'              => $product->rental_max_days !== null ? (int) $product->rental_max_days : null,
            'rental_late_fee_multiplier'   => $product->rental_late_fee_multiplier !== null ? (float) $product->rental_late_fee_multiplier : null,
            'rental_needs_cleaning'        => (bool) $product->rental_needs_cleaning,
            'is_dynamic_pricing'           => (bool) $product->is_dynamic_pricing,
            'dynamic_price_qty_linked'     => (bool) $product->dynamic_price_qty_linked,
            'is_changeable_price'          => (bool) $product->is_changeable_price,
            'track_serial'                 => (bool) $product->track_serial,
            ...app(\Modules\Product\Services\ProductInstallmentService::class)->toArray($product),
        ];
    }

    /**
     * @return list<array{
     *     id: int,
     *     label: string,
     *     quantity_remaining: float,
     *     unit_cost: float,
     *     unit_sell_price: float,
     *     received_at: ?string,
     * }>
     */
    public function sellableLayersForProduct(
        Product $product,
        ?int $branchId = null,
        bool $branchStockSeparate = false,
    ): array {
        $product->loadMissing('business');

        $layers = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id)
            ->where('quantity_remaining', '>', 0)
            ->when(
                $branchStockSeparate && $branchId !== null,
                fn ($q) => $q->where('branch_id', $branchId),
            )
            ->with(['goodsReceiveNoteItem.goodsReceiveNote'])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($layers as $layer) {
            $sell = $layer->selling_unit_price !== null
                ? (float) $layer->selling_unit_price
                : ($this->stockLayers->defaultSellingUnitPrice(
                    $product->business,
                    $product,
                    (float) $layer->unit_cost,
                ) ?? (float) $layer->unit_cost);

            $grn = $layer->goodsReceiveNoteItem?->goodsReceiveNote;
            $label = $layer->received_at?->format('M j, Y') ?? ('Batch #'.$layer->id);
            if ($grn?->grn_number) {
                $label .= ' · '.$grn->grn_number;
            }

            $out[] = [
                'id' => (int) $layer->id,
                'batch_sku' => $layer->batch_sku,
                'label' => $label,
                'quantity_remaining' => round((float) $layer->quantity_remaining, 3),
                'unit_cost' => round((float) $layer->unit_cost, 2),
                'unit_sell_price' => round($sell, 2),
                'received_at' => $layer->received_at?->toDateString(),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{id: int, name: string, price: float, item_type: string}>
     */
    public function serviceCardsForPos(Business $business): array
    {
        return ServiceItem::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'duration_minutes', 'has_warranty', 'custom_requirement_enabled', 'custom_requirement_fields'])
            ->map(static fn (ServiceItem $s): array => [
                'id'        => (int) $s->id,
                'name'      => $s->name,
                'price'     => round((float) $s->price, 2),
                'item_type' => 'service',
                'duration_minutes'            => $s->duration_minutes,
                'duration_label'              => $s->durationLabel(),
                'has_warranty'                => (bool) $s->has_warranty,
                'custom_requirement_enabled'  => (bool) $s->custom_requirement_enabled,
                'custom_requirement_fields'   => $s->custom_requirement_fields ?? [],
            ])
            ->all();
    }

    public function findSellableProductBySku(Business $business, string $sku): ?Product
    {
        $term = trim($sku);
        if ($term === '') {
            return null;
        }

        return $business->products()
            ->where('is_active', true)
            ->where('is_bundle', false)
            ->where('sku', $term)
            ->first();
    }

    /**
     * Find a product and its specific stock layer by scanning a batch SKU
     * (e.g. PRD-IIW3ZFGK-02 → product for PRD-IIW3ZFGK + layer #2).
     *
     * @return array{product: Product, layer: \Modules\Product\Models\ProductStockLayer}|null
     */
    public function findProductByBatchSku(Business $business, string $batchSku): ?array
    {
        $term = trim($batchSku);
        if ($term === '') {
            return null;
        }

        $layer = \Modules\Product\Models\ProductStockLayer::query()
            ->where('batch_sku', $term)
            ->where('business_id', $business->id)
            ->with('product')
            ->first();

        if ($layer === null) {
            return null;
        }

        $product = $layer->product;
        if (! $product instanceof Product || ! $product->is_active) {
            return null;
        }

        return ['product' => $product, 'layer' => $layer];
    }

    /**
     * @return array{
     *     unit_sell_price: ?float,
     *     stock_quantity: float,
     *     has_layers: bool,
     * }
     */
    public function posMetaForProduct(
        Product $product,
        ?int $branchId = null,
        bool $branchStockSeparate = false,
    ): array {
        $product->loadMissing('business');
        $layer = $this->nextFifoLayer($product, $branchId, $branchStockSeparate);

        $unitSell = $layer !== null
            ? ($layer->selling_unit_price !== null ? (float) $layer->selling_unit_price : null)
            : ($product->unit_price !== null ? (float) $product->unit_price : null);

        if ($unitSell === null && $layer !== null) {
            $unitSell = $this->stockLayers->defaultSellingUnitPrice(
                $product->business,
                $product,
                (float) $layer->unit_cost,
            );
        }

        $stockQuantity = $branchStockSeparate && $branchId !== null
            ? (float) ProductStockLayer::query()
                ->where('product_id', $product->id)
                ->where('business_id', $product->business_id)
                ->where('branch_id', $branchId)
                ->sum('quantity_remaining')
            : (float) $product->stock_quantity;

        return [
            'unit_sell_price' => $unitSell,
            'stock_quantity' => round($stockQuantity, 3),
            'has_layers' => $layer !== null,
        ];
    }

    /**
     * @param  Collection<int, Collection>  $suCandidatesById  Discount candidates grouped by product_selling_unit_id
     * @return list<array{id: int, label: string, conversion_factor: float, selling_price: ?float, display_price: float, discounted_price: ?float, discount: ?array, stock_in_units: float}>
     */
    private function sellingUnitsForProduct(Product $product, Collection $suCandidatesById = new Collection()): array
    {
        $basePrice = $product->unit_price !== null ? (float) $product->unit_price : null;
        $stockQty  = (float) $product->stock_quantity;

        return $product->sellingUnits->map(function (ProductSellingUnit $u) use ($basePrice, $stockQty, $suCandidatesById) {
            $factor       = max(0.000001, (float) $u->conversion_factor);
            $displayPrice = $u->displaySellingPrice($basePrice);
            $discount     = PricingCandidates::pickBest($suCandidatesById->get($u->id, collect()), $displayPrice);
            $discountedPrice = null;
            $discountData    = null;

            if ($discount !== null) {
                $discount->setRelation('sellingUnit', $u);
                $amount           = $discount->discount_type === 'percentage'
                    ? round($displayPrice * ((float) $discount->discount_value / 100), 2)
                    : (float) $discount->discount_value;
                $final            = max(0.0, $displayPrice - $amount);
                $discountedPrice  = round($final, 2);
                $discountData     = [
                    'name'        => $discount->name,
                    'type'        => $discount->discount_type,
                    'value'       => (float) $discount->discount_value,
                    'amount'      => round($amount, 2),
                    'final_price' => $discountedPrice,
                ];
            }

            return [
                'id'              => (int) $u->id,
                'label'           => $u->label,
                'conversion_factor' => $factor,
                'selling_price'   => $u->selling_price !== null ? round((float) $u->selling_price, 2) : null,
                'display_price'   => $discountedPrice ?? $displayPrice,
                'original_display_price' => $discountedPrice !== null ? $displayPrice : null,
                'discount'        => $discountData,
                'stock_in_units'  => floor($stockQty / $factor),
            ];
        })->all();
    }

    public function nextFifoLayer(
        Product $product,
        ?int $branchId = null,
        bool $branchStockSeparate = false,
    ): ?ProductStockLayer {
        return ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id)
            ->where('quantity_remaining', '>', 0)
            ->when(
                $branchStockSeparate && $branchId !== null,
                fn ($q) => $q->where('branch_id', $branchId),
            )
            ->orderBy('received_at')
            ->orderBy('id')
            ->first();
    }
}
