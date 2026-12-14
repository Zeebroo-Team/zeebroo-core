<?php

namespace Modules\Product\Services;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\FileManager\Models\FileManagerFile;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductAttribute;
use Modules\Product\Models\ProductAttributeValue;
use Modules\Product\Models\ProductStockLayer;
use Modules\Product\Models\ProductVariantValue;

/**
 * Product variants (Polo T-Shirt -> Red / M, Red / L, Blue / M ...).
 *
 * Every variant is a normal products row with parent_product_id = the main
 * product, so stock batches, FIFO, sales, returns, GRN and barcode lookup work
 * on it unchanged. The main product never holds stock itself.
 *
 * Variant SKU = main SKU + "-" + value codes in attribute order (123-RED-M);
 * its batch barcodes follow the existing rule (123-RED-M-01).
 */
class ProductVariantService
{
    public const SETTING_KEY = 'pos.product_variants_enabled';

    public const MAX_ATTRIBUTES = 3;

    public const MAX_VARIANTS = 200;

    /** Fields every variant copies from its main product (kept in sync on edit). */
    private const INHERITED_FIELDS = [
        'branch_id',
        'product_unit_id',
        'unit',
        'model_no',
        'description',
        'tags',
        'origin_country_id',
        'manufacture_country_id',
        'has_warranty',
        'warranty_duration',
        'track_expiry',
        'courier_delivery',
        'delivery_methods',
        'loyalty_redeemable',
        'loyalty_offer_type',
        'loyalty_offer_value',
        'is_customer_required',
        'item_wise_tax',
        'item_wise_discount',
        'is_changeable_price',
        'is_installment',
        'installment_settings',
        'track_serial',
    ];

    public function __construct(
        private readonly ProductStockLayerService $stockLayers,
        private readonly ProductSkuGeneratorService $skuGenerator,
    ) {
    }

    public function enabled(Business $business): bool
    {
        return (bool) $business->getSetting(self::SETTING_KEY, false);
    }

    /**
     * Create / update the variants of a main product.
     *
     * $rows: list of [
     *   id?: int (existing variant), value_ids: list<int> (one per attribute),
     *   sku?: ?string (blank = generated), unit_price: number, cost_price?: ?number,
     *   wholesale_price?: ?number, is_active?: bool, file_manager_file_id?: ?int,
     *   opening_quantity?: ?number (new variants only)
     * ]
     * Variants left out of $rows are not touched (use is_active = false to hide one).
     *
     * @param  list<int>  $attributeIds
     * @param  list<array<string, mixed>>  $rows
     * @return EloquentCollection<int, Product>
     */
    public function sync(Business $business, Product $parent, array $attributeIds, array $rows, ?int $branchId = null): EloquentCollection
    {
        if (! $this->enabled($business)) {
            throw ValidationException::withMessages([
                'variants' => 'Product variants are turned off. Turn them on in Settings first.',
            ]);
        }

        return DB::transaction(function () use ($business, $parent, $attributeIds, $rows, $branchId) {
            /** @var Product $parent */
            $parent = Product::query()
                ->whereKey($parent->id)
                ->where('business_id', $business->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertCanHaveVariants($parent);

            $attributeIds = $this->validatedAttributeIds($business, $parent, $attributeIds);
            $attributes = ProductAttribute::query()
                ->whereIn('id', $attributeIds)
                ->with('values')
                ->get()
                ->keyBy('id');

            /** @var array<int, ProductAttributeValue> $valuesById */
            $valuesById = [];
            foreach ($attributes as $attribute) {
                foreach ($attribute->values as $value) {
                    $valuesById[(int) $value->id] = $value;
                }
            }

            $existing = $parent->variants()->with('variantValues')->get()->keyBy('id');
            $existingByCombo = [];
            foreach ($existing as $variant) {
                $existingByCombo[$this->comboKeyFromVariant($variant, $attributeIds)] = (int) $variant->id;
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['variants' => 'Add at least one variant.']);
            }

            // Make sure the main product has a SKU to build variant SKUs from
            if (blank($parent->sku)) {
                $parent->sku = $this->skuGenerator->generate($business, $parent, $parent->name);
                $parent->save();
            }

            $plans = [];
            $errors = [];
            $seenCombos = [];
            $seenSkus = [];
            $newCount = 0;

            foreach (array_values($rows) as $i => $row) {
                $ordered = $this->orderedValues($attributeIds, (array) ($row['value_ids'] ?? []), $valuesById, $i);
                $combo = implode('-', array_map(fn (ProductAttributeValue $v) => $v->id, $ordered));

                if (isset($seenCombos[$combo])) {
                    $errors["variants.$i.value_ids"] = 'This combination is listed twice.';
                    continue;
                }
                $seenCombos[$combo] = true;

                $variantId = ! empty($row['id']) ? (int) $row['id'] : ($existingByCombo[$combo] ?? null);
                $variant = $variantId !== null ? $existing->get($variantId) : null;

                if ($variantId !== null && $variant === null) {
                    $errors["variants.$i.id"] = 'This variant does not belong to the product.';
                    continue;
                }
                if ($variant !== null && ($existingByCombo[$combo] ?? null) !== (int) $variant->id) {
                    $errors["variants.$i.value_ids"] = 'The options of an existing variant cannot be changed.';
                    continue;
                }
                if ($variant === null) {
                    $newCount++;
                }

                $label = implode(' / ', array_map(fn (ProductAttributeValue $v) => $v->name, $ordered));

                $sku = trim((string) ($row['sku'] ?? ''));
                if ($sku === '') {
                    $sku = $variant !== null && filled($variant->sku)
                        ? (string) $variant->sku
                        : $parent->sku.'-'.implode('-', array_map(fn (ProductAttributeValue $v) => $v->code, $ordered));
                }
                if (mb_strlen($sku) > 120) {
                    $errors["variants.$i.sku"] = 'The SKU may not be longer than 120 characters.';
                    continue;
                }
                $skuKey = mb_strtolower($sku);
                if (isset($seenSkus[$skuKey])) {
                    $errors["variants.$i.sku"] = "The SKU \"$sku\" is used by two variants.";
                    continue;
                }
                $seenSkus[$skuKey] = true;

                if ($this->skuTaken($business, $sku, $variant?->id)) {
                    $errors["variants.$i.sku"] = "The SKU \"$sku\" is already used by another product or batch barcode.";
                    continue;
                }

                $price = $row['unit_price'] ?? null;
                if (! is_numeric($price) || (float) $price < 0) {
                    $errors["variants.$i.unit_price"] = "Enter a selling price for $label.";
                    continue;
                }
                $cost = $this->nullableMoney($row['cost_price'] ?? null);
                $wholesale = $this->nullableMoney($row['wholesale_price'] ?? null);
                if ($cost === false || $wholesale === false) {
                    $errors["variants.$i.cost_price"] = "Prices for $label must be 0 or more.";
                    continue;
                }

                // Per-variant loyalty prices: only when sent, so older clients leave them alone.
                $loyalty = [];
                foreach (['loyalty_price', 'loyalty_wholesale_price'] as $key) {
                    if (array_key_exists($key, $row)) {
                        $loyalty[$key] = $this->nullableMoney($row[$key]);
                    }
                }
                if (in_array(false, $loyalty, true)) {
                    $errors["variants.$i.loyalty_price"] = "Loyalty prices for $label must be 0 or more.";
                    continue;
                }

                $fileId = ! empty($row['file_manager_file_id']) ? (int) $row['file_manager_file_id'] : null;
                if ($fileId !== null && ! FileManagerFile::query()->whereKey($fileId)->where('business_id', $business->id)->exists()) {
                    $errors["variants.$i.file_manager_file_id"] = 'The selected image is not available.';
                    continue;
                }

                $openingQty = $variant === null && is_numeric($row['opening_quantity'] ?? null)
                    ? (float) $row['opening_quantity']
                    : 0.0;
                if ($openingQty < 0) {
                    $errors["variants.$i.opening_quantity"] = 'Opening stock cannot be negative.';
                    continue;
                }

                $plans[] = [
                    'variant'    => $variant,
                    'values'     => $ordered,
                    'label'      => $label,
                    'sku'        => $sku,
                    'unit_price' => round((float) $price, 2),
                    'cost_price' => $cost,
                    'wholesale'  => $wholesale,
                    'loyalty'    => $loyalty,
                    'is_active'  => array_key_exists('is_active', $row) ? filter_var($row['is_active'], FILTER_VALIDATE_BOOLEAN) : true,
                    'file_id'    => $fileId,
                    'keep_file'  => ! array_key_exists('file_manager_file_id', $row),
                    'opening'    => round($openingQty, 3),
                ];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            if ($existing->count() + $newCount > self::MAX_VARIANTS) {
                throw ValidationException::withMessages([
                    'variants' => 'A product can have at most '.self::MAX_VARIANTS.' variants.',
                ]);
            }

            $inherited = $this->inheritedValues($parent);
            $loyaltyPriced = $this->loyaltyPriced($parent);
            $categoryIds = $parent->categories()->pluck('product_categories.id')->all();
            $brandIds = $parent->brands()->pluck('product_brands.id')->all();

            foreach ($plans as $plan) {
                /** @var Product|null $variant */
                $variant = $plan['variant'];
                $fill = array_merge($inherited, [
                    'name'            => $parent->name.' - '.$plan['label'],
                    'variant_label'   => $plan['label'],
                    'sku'             => $plan['sku'],
                    'unit_price'      => $plan['unit_price'],
                    'cost_price'      => $plan['cost_price'],
                    'wholesale_price' => $plan['wholesale'],
                    'is_active'       => $plan['is_active'],
                ], $loyaltyPriced
                    ? $plan['loyalty']
                    : ['loyalty_price' => null, 'loyalty_wholesale_price' => null]);
                if (! $plan['keep_file'] || $variant === null) {
                    $fill['file_manager_file_id'] = $plan['file_id'];
                }

                if ($variant === null) {
                    $variant = Product::query()->create(array_merge($fill, [
                        'business_id'       => $business->id,
                        'parent_product_id' => $parent->id,
                        'stock_quantity'    => 0,
                        'is_bundle'         => false,
                        'has_variants'      => false,
                    ]));

                    foreach ($plan['values'] as $value) {
                        ProductVariantValue::query()->create([
                            'product_id'                 => $variant->id,
                            'product_attribute_id'       => $value->product_attribute_id,
                            'product_attribute_value_id' => $value->id,
                        ]);
                    }

                    $variant->categories()->sync($categoryIds);
                    $variant->brands()->sync($brandIds);

                    if ($plan['opening'] > 0) {
                        $this->stockLayers->createManualLayer(
                            $business,
                            $variant,
                            $plan['opening'],
                            (float) ($plan['cost_price'] ?? 0),
                            $plan['unit_price'],
                            $plan['wholesale'],
                            $branchId,
                        );
                    }

                    continue;
                }

                $oldPrice = (float) $variant->unit_price;
                $variant->fill($fill)->save();
                // Same rule as editing a normal product: batches that followed the
                // old price move to the new one.
                $this->stockLayers->moveBatchesToProductPrice($variant, $oldPrice);
            }

            $parent->has_variants = true;
            $parent->variant_attribute_ids = $attributeIds;
            $minPrice = $parent->variants()->where('is_active', true)->min('unit_price');
            if ($minPrice !== null) {
                $parent->unit_price = $minPrice;
            }
            $parent->save();

            return $parent->variants()->with(['variantValues', 'imageFile'])->get();
        });
    }

    /**
     * Copy the main product's shared fields, name, categories and brands to its
     * variants after the main product was edited. Prices, SKU and stock are never touched.
     */
    public function propagateFromParent(Product $parent): void
    {
        if (! $parent->has_variants) {
            return;
        }

        $parent->refresh();
        $inherited = $this->inheritedValues($parent);
        $categoryIds = $parent->categories()->pluck('product_categories.id')->all();
        $brandIds = $parent->brands()->pluck('product_brands.id')->all();

        DB::transaction(function () use ($parent, $inherited, $categoryIds, $brandIds) {
            foreach ($parent->variants()->get() as $variant) {
                $fill = $inherited;
                $fill['name'] = $parent->name.(filled($variant->variant_label) ? ' - '.$variant->variant_label : '');
                if (! $this->loyaltyPriced($parent)) {
                    $fill['loyalty_price'] = null;
                    $fill['loyalty_wholesale_price'] = null;
                }
                $variant->fill($fill)->save();
                $variant->categories()->sync($categoryIds);
                $variant->brands()->sync($brandIds);
            }
        });
    }

    /**
     * Stock / price summary of main products for list cards.
     *
     * @param  list<int>  $parentIds
     * @return array<int, array{variant_count: int, stock_quantity: float, price_min: ?float, price_max: ?float}>
     */
    public function parentSummaries(Business $business, array $parentIds, ?int $branchId = null, bool $branchStockSeparate = false): array
    {
        if ($parentIds === []) {
            return [];
        }

        $variants = Product::query()
            ->where('business_id', $business->id)
            ->whereIn('parent_product_id', $parentIds)
            ->where('is_active', true)
            ->get(['id', 'parent_product_id', 'stock_quantity', 'unit_price']);

        $childIds = $variants->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Next FIFO batch price and remaining stock per variant
        $fifoPrice = [];
        $layerStock = [];
        foreach (array_chunk($childIds, 1000) as $chunk) {
            ProductStockLayer::query()
                ->where('business_id', $business->id)
                ->whereIn('product_id', $chunk)
                ->where('quantity_remaining', '>', 0)
                ->when($branchStockSeparate && $branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->orderBy('received_at')
                ->orderBy('id')
                ->get(['product_id', 'selling_unit_price', 'quantity_remaining'])
                ->each(function ($layer) use (&$fifoPrice, &$layerStock) {
                    $pid = (int) $layer->product_id;
                    if (! array_key_exists($pid, $fifoPrice) && $layer->selling_unit_price !== null) {
                        $fifoPrice[$pid] = (float) $layer->selling_unit_price;
                    }
                    $layerStock[$pid] = ($layerStock[$pid] ?? 0.0) + (float) $layer->quantity_remaining;
                });
        }

        $out = [];
        foreach ($parentIds as $pid) {
            $out[(int) $pid] = ['variant_count' => 0, 'stock_quantity' => 0.0, 'price_min' => null, 'price_max' => null];
        }

        foreach ($variants as $v) {
            $pid = (int) $v->parent_product_id;
            $id = (int) $v->id;
            $stock = $branchStockSeparate && $branchId !== null ? ($layerStock[$id] ?? 0.0) : (float) $v->stock_quantity;
            $price = $fifoPrice[$id] ?? ($v->unit_price !== null ? (float) $v->unit_price : null);

            $out[$pid]['variant_count']++;
            $out[$pid]['stock_quantity'] = round($out[$pid]['stock_quantity'] + $stock, 3);
            if ($price !== null) {
                $out[$pid]['price_min'] = $out[$pid]['price_min'] === null ? $price : min($out[$pid]['price_min'], $price);
                $out[$pid]['price_max'] = $out[$pid]['price_max'] === null ? $price : max($out[$pid]['price_max'], $price);
            }
        }

        return $out;
    }

    /**
     * Delete a variant created by mistake. Refused once it has any stock or
     * document history - deactivate it instead (deleting would cascade into sales).
     */
    public function deleteVariant(Product $variant): void
    {
        if (! $variant->isVariant()) {
            throw ValidationException::withMessages(['variant' => 'This product is not a variant.']);
        }

        if ($this->hasHistory($variant)) {
            throw ValidationException::withMessages([
                'variant' => 'This variant has stock or sales history and cannot be deleted. Turn it off (inactive) instead.',
            ]);
        }

        DB::transaction(function () use ($variant) {
            $parentId = (int) $variant->parent_product_id;
            $variant->delete();

            $parent = Product::query()->whereKey($parentId)->lockForUpdate()->first();
            if ($parent !== null && ! $parent->variants()->exists()) {
                $parent->has_variants = false;
                $parent->variant_attribute_ids = null;
                $parent->save();
            }
        });
    }

    /** True when deleting the product would remove stock or document history. */
    public function hasHistory(Product $product): bool
    {
        if (abs((float) $product->stock_quantity) > 0.0005) {
            return true;
        }

        $tables = [
            'product_stock_layers', 'pos_sale_items', 'pos_sale_return_items', 'purchase_items',
            'goods_receive_note_items', 'invoice_items', 'quotation_items', 'stock_transfer_lines',
            'stock_audit_lines', 'pos_product_rentals', 'customer_subscriptions',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('product_id', $product->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function formatVariant(Product $variant): array
    {
        $variant->loadMissing(['variantValues', 'imageFile']);

        return [
            'id'                   => (int) $variant->id,
            'parent_product_id'    => (int) $variant->parent_product_id,
            'name'                 => $variant->name,
            'variant_label'        => $variant->variant_label,
            'sku'                  => $variant->sku,
            'unit_price'           => $variant->unit_price !== null ? (float) $variant->unit_price : null,
            'cost_price'           => $variant->cost_price !== null ? (float) $variant->cost_price : null,
            'wholesale_price'      => $variant->wholesale_price !== null ? (float) $variant->wholesale_price : null,
            'loyalty_price'           => $variant->loyalty_price !== null ? (float) $variant->loyalty_price : null,
            'loyalty_wholesale_price' => $variant->loyalty_wholesale_price !== null ? (float) $variant->loyalty_wholesale_price : null,
            'stock_quantity'       => round((float) $variant->stock_quantity, 3),
            'is_active'            => (bool) $variant->is_active,
            'file_manager_file_id' => $variant->file_manager_file_id,
            'image_url'            => $variant->imageUrl(),
            'value_ids'            => $variant->variantValues
                ->mapWithKeys(fn (ProductVariantValue $vv) => [(int) $vv->product_attribute_id => (int) $vv->product_attribute_value_id])
                ->all(),
        ];
    }

    private function assertCanHaveVariants(Product $parent): void
    {
        if ($parent->isVariant()) {
            throw ValidationException::withMessages(['variants' => 'A variant cannot have its own variants.']);
        }

        foreach ([
            'is_bundle'          => 'Bundle',
            'is_rental'          => 'Rental',
            'is_subscription'    => 'Subscription',
            'is_dynamic_pricing' => 'Dynamic Pricing',
        ] as $flag => $label) {
            if ($parent->{$flag}) {
                throw ValidationException::withMessages([
                    'variants' => "$label products cannot have variants. Turn off $label first.",
                ]);
            }
        }

        if (! $parent->has_variants) {
            $hasStock = abs((float) $parent->stock_quantity) > 0.0005
                || ProductStockLayer::query()->where('product_id', $parent->id)->where('quantity_remaining', '>', 0)->exists();

            if ($hasStock) {
                throw ValidationException::withMessages([
                    'variants' => 'This product still has stock. Sell or adjust it to 0 before adding variants, or create a new product with variants.',
                ]);
            }
        }
    }

    /**
     * @param  list<mixed>  $attributeIds
     * @return list<int>
     */
    private function validatedAttributeIds(Business $business, Product $parent, array $attributeIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $attributeIds)));
        $ids = array_values(array_filter($ids, fn ($id) => $id > 0));

        if ($ids === [] || count($ids) > self::MAX_ATTRIBUTES) {
            throw ValidationException::withMessages([
                'attribute_ids' => 'Choose 1 to '.self::MAX_ATTRIBUTES.' variant attributes.',
            ]);
        }

        $owned = ProductAttribute::query()->where('business_id', $business->id)->whereIn('id', $ids)->count();
        if ($owned !== count($ids)) {
            throw ValidationException::withMessages(['attribute_ids' => 'One of the selected attributes is not available.']);
        }

        $current = array_map('intval', (array) ($parent->variant_attribute_ids ?? []));
        if ($parent->has_variants && $current !== [] && $current !== $ids && $parent->variants()->exists()) {
            throw ValidationException::withMessages([
                'attribute_ids' => 'The attributes of a product with variants cannot be changed. Add new values instead.',
            ]);
        }

        return $ids;
    }

    /**
     * @param  list<int>  $attributeIds
     * @param  list<mixed>  $valueIds
     * @param  array<int, ProductAttributeValue>  $valuesById
     * @return list<ProductAttributeValue>
     */
    private function orderedValues(array $attributeIds, array $valueIds, array $valuesById, int $row): array
    {
        $byAttribute = [];
        foreach ($valueIds as $valueId) {
            $value = $valuesById[(int) $valueId] ?? null;
            if ($value === null) {
                throw ValidationException::withMessages([
                    "variants.$row.value_ids" => 'One of the selected options is not available.',
                ]);
            }
            $attrId = (int) $value->product_attribute_id;
            if (isset($byAttribute[$attrId])) {
                throw ValidationException::withMessages([
                    "variants.$row.value_ids" => 'Choose only one option per attribute.',
                ]);
            }
            $byAttribute[$attrId] = $value;
        }

        $ordered = [];
        foreach ($attributeIds as $attrId) {
            if (! isset($byAttribute[$attrId])) {
                throw ValidationException::withMessages([
                    "variants.$row.value_ids" => 'Choose an option for every attribute.',
                ]);
            }
            $ordered[] = $byAttribute[$attrId];
        }

        return $ordered;
    }

    /**
     * @param  list<int>  $attributeIds
     */
    private function comboKeyFromVariant(Product $variant, array $attributeIds): string
    {
        $byAttr = $variant->variantValues
            ->mapWithKeys(fn (ProductVariantValue $vv) => [(int) $vv->product_attribute_id => (int) $vv->product_attribute_value_id]);

        return implode('-', array_map(fn ($attrId) => $byAttr[$attrId] ?? 0, $attributeIds));
    }

    /** A product SKU or a batch barcode anywhere in the business already uses this code. */
    private function skuTaken(Business $business, string $sku, ?int $exceptProductId): bool
    {
        $productTaken = Product::query()
            ->where('business_id', $business->id)
            ->where('sku', $sku)
            ->when($exceptProductId !== null, fn ($q) => $q->whereKeyNot($exceptProductId))
            ->exists();

        if ($productTaken) {
            return true;
        }

        return ProductStockLayer::query()
            ->where('business_id', $business->id)
            ->where('batch_sku', $sku)
            ->when($exceptProductId !== null, fn ($q) => $q->where('product_id', '!=', $exceptProductId))
            ->exists();
    }

    /** null for blank, the rounded amount, or false when negative / not a number. */
    /**
     * Variant loyalty prices only mean something while the main product is loyalty
     * redeemable with an offer that charges a price (not Free / Not for sale).
     */
    private function loyaltyPriced(Product $parent): bool
    {
        return (bool) $parent->loyalty_redeemable
            && ! in_array($parent->loyalty_offer_type, [ProductLoyaltyPricingService::OFFER_FREE, ProductLoyaltyPricingService::OFFER_NOT_FOR_SALE], true);
    }

    private function nullableMoney(mixed $value): float|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value) || (float) $value < 0) {
            return false;
        }

        return round((float) $value, 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function inheritedValues(Product $parent): array
    {
        $out = [];
        foreach (self::INHERITED_FIELDS as $field) {
            $out[$field] = $parent->getAttribute($field);
        }

        return $out;
    }
}
