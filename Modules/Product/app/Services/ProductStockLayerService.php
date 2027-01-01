<?php

namespace Modules\Product\Services;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductStockLayer;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Models\GoodsReceiveNoteItem;

class ProductStockLayerService
{
    public function defaultSellingUnitPrice(Business $business, Product $product, float $unitCost): ?float
    {
        // The product's own selling price always wins; the markup is only a fallback
        // for products that have no selling price set.
        if ($product->unit_price !== null && (float) $product->unit_price > 0) {
            return round((float) $product->unit_price, 2);
        }

        if ($unitCost <= 0) {
            return null;
        }

        $markup = (float) get_settings('product.stock_selling_markup_percent', 25, $business);
        if ($markup > 0) {
            return round($unitCost * (1 + ($markup / 100)), 2);
        }

        return round($unitCost, 2);
    }

    public function resolveSellingUnitPrice(
        Business $business,
        Product $product,
        float $unitCost,
        mixed $provided,
    ): ?float {
        if ($provided !== null && $provided !== '') {
            return round(max(0, (float) $provided), 2);
        }

        return $this->defaultSellingUnitPrice($business, $product, $unitCost);
    }

    public function applyFromGrn(GoodsReceiveNote $grn): void
    {
        if ($grn->stock_applied) {
            return;
        }

        $grn->load(['items.product', 'business']);

        foreach ($grn->items as $item) {
            $product = $item->product;
            if (!$product instanceof Product) {
                continue;
            }

            $layer = $this->createLayerFromGrnItem($item, $grn, $item->selling_unit_price !== null ? (float) $item->selling_unit_price : null);

            $product->stock_quantity = round((float) $product->stock_quantity + (float) $item->quantity_received, 3);
            $product->save();

            // Serial-tracked product: the line's serials come into stock on this batch
            if (! empty($item->serial_numbers)) {
                app(ProductSerialService::class)->applyGrnItem($item, $layer, $grn->branch_id !== null ? (int) $grn->branch_id : null);
            }
        }

        if ($grn->isOutsourced()) {
            app(\Modules\Restaurant\Services\OutsourceStockService::class)->receive($grn);
        }
        if ($grn->isHotel()) {
            app(\Modules\Hotel\Services\HotelStockService::class)->receive($grn);
        }

        $grn->stock_applied = true;
        $grn->save();
    }

    public function createLayerFromGrnItem(
        GoodsReceiveNoteItem $item,
        GoodsReceiveNote $grn,
        ?float $sellingUnitPrice = null,
    ): ProductStockLayer {
        $product = $item->product;
        if (!$product instanceof Product) {
            throw ValidationException::withMessages([
                'items' => 'Cannot create stock layer without a product.',
            ]);
        }

        $business = $grn->business ?? $product->business;
        $resolvedSell = $this->resolveSellingUnitPrice(
            $business,
            $product,
            (float) $item->unit_cost,
            $sellingUnitPrice ?? $item->selling_unit_price,
        );

        if ($item->selling_unit_price === null && $resolvedSell !== null) {
            $item->selling_unit_price = $resolvedSell;
            $item->save();
        }

        $layer = ProductStockLayer::query()->updateOrCreate(
            ['goods_receive_note_item_id' => $item->id],
            [
                'business_id' => (int) $grn->business_id,
                'branch_id' => $grn->branch_id ?? null,
                'product_id' => (int) $item->product_id,
                'quantity_received' => (float) $item->quantity_received,
                'quantity_remaining' => (float) $item->quantity_received,
                'unit_cost' => (float) $item->unit_cost,
                'selling_unit_price' => $resolvedSell,
                'received_at' => $grn->received_date,
            ],
        );

        $this->assignBatchSku($layer, $product);

        return $layer;
    }

    public function reverseForGrn(GoodsReceiveNote $grn): void
    {
        if (!$grn->stock_applied) {
            return;
        }

        $grn->load('items.product');

        foreach ($grn->items as $item) {
            if (! empty($item->serial_numbers)) {
                app(ProductSerialService::class)->reverseGrnItem($item);
            }

            ProductStockLayer::query()
                ->where('goods_receive_note_item_id', $item->id)
                ->delete();

            $product = $item->product;
            if (!$product instanceof Product) {
                continue;
            }

            $product->stock_quantity = max(
                0.0,
                round((float) $product->stock_quantity - (float) $item->quantity_received, 3),
            );
            $product->save();
        }

        $grn->stock_applied = false;
        $grn->save();
    }

    /**
     * @return EloquentCollection<int, ProductStockLayer>
     */
    public function listForProduct(Product $product): EloquentCollection
    {
        $this->backfillFromAppliedGrns($product);

        return ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id)
            ->with(['goodsReceiveNoteItem.goodsReceiveNote.purchase', 'branch'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get();
    }

    public function backfillFromAppliedGrns(Product $product): void
    {
        $existingItemIds = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->whereNotNull('goods_receive_note_item_id')
            ->pluck('goods_receive_note_item_id');

        GoodsReceiveNoteItem::query()
            ->where('product_id', $product->id)
            ->whereNotIn('id', $existingItemIds)
            ->whereHas('goodsReceiveNote', fn ($query) => $query
                ->where('business_id', $product->business_id)
                ->where('stock_applied', true))
            ->with(['goodsReceiveNote', 'product'])
            ->orderBy('id')
            ->each(function (GoodsReceiveNoteItem $item): void {
                $grn = $item->goodsReceiveNote;
                if ($grn === null) {
                    return;
                }

                $this->createLayerFromGrnItem($item, $grn, $item->selling_unit_price !== null ? (float) $item->selling_unit_price : null);
            });
    }

    public function createManualLayer(
        Business $business,
        Product $product,
        float $quantity,
        float $unitCost,
        ?float $sellingUnitPrice = null,
        ?float $wholesaleUnitPrice = null,
        ?int $branchId = null,
    ): ProductStockLayer {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'stock_quantity' => 'Quantity must be greater than zero.',
            ]);
        }

        if ($product->has_variants) {
            // A main product with variants never holds stock - its variants do
            throw ValidationException::withMessages([
                'stock_quantity' => 'Add stock to a variant of '.$product->name.', not to the main product.',
            ]);
        }

        $unitCost = round(max(0, $unitCost), 2);
        $sell = $this->resolveSellingUnitPrice($business, $product, $unitCost, $sellingUnitPrice);
        $wholesale = $wholesaleUnitPrice !== null ? round(max(0, $wholesaleUnitPrice), 2) : null;

        $layer = ProductStockLayer::query()->create([
            'business_id' => $business->id,
            'branch_id' => $branchId,
            'product_id' => $product->id,
            'goods_receive_note_item_id' => null,
            'quantity_received' => round($quantity, 3),
            'quantity_remaining' => round($quantity, 3),
            'unit_cost' => $unitCost,
            'selling_unit_price' => $sell,
            'wholesale_unit_price' => $wholesale,
            'received_at' => now()->toDateString(),
        ]);

        $this->assignBatchSku($layer, $product);

        $product->stock_quantity = round((float) $product->stock_quantity + $quantity, 3);
        $product->save();

        return $layer;
    }

    /**
     * Assign a sequential batch SKU (e.g. PRD-IIW3ZFGK-02) to a stock layer.
     * Only runs when the product has a SKU and the layer has no batch_sku yet.
     */
    public function assignBatchSku(ProductStockLayer $layer, Product $product): void
    {
        if (! $product->sku || $layer->batch_sku !== null) {
            return;
        }

        // This layer's ordinal position among all layers for the product (1-indexed)
        $position = (int) ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id)
            ->where('id', '<=', $layer->id)
            ->count();

        for ($attempt = 0; $attempt < 500; $attempt++) {
            $candidate = $product->sku . '-' . str_pad((string) ($position + $attempt), 2, '0', STR_PAD_LEFT);
            $taken = ProductStockLayer::query()
                ->where('batch_sku', $candidate)
                ->where('id', '!=', $layer->id)
                ->exists();
            if (! $taken) {
                $layer->batch_sku = $candidate;
                $layer->save();
                return;
            }
        }
    }

    /**
     * Backfill batch_sku for all layers of a product that don't have one yet.
     * Layers are numbered in ascending ID order.
     */
    public function backfillBatchSkus(Product $product): void
    {
        if (! $product->sku) {
            return;
        }

        $layers = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id)
            ->orderBy('id')
            ->get();

        foreach ($layers as $layer) {
            $this->assignBatchSku($layer, $product);
        }
    }

    public function updateSellingPrice(ProductStockLayer $layer, ?float $sellingUnitPrice): ProductStockLayer
    {
        $layer->selling_unit_price = $sellingUnitPrice !== null ? round(max(0, $sellingUnitPrice), 2) : null;
        $layer->save();

        if ($layer->goods_receive_note_item_id) {
            GoodsReceiveNoteItem::query()
                ->whereKey($layer->goods_receive_note_item_id)
                ->update(['selling_unit_price' => $layer->selling_unit_price]);
        }

        return $layer->refresh();
    }

    /**
     * Checkout sells from batches whenever a product has any, so a stock count typed
     * on the product must be mirrored in its batches or the POS refuses the sale.
     * Raising the count adds an adjustment batch for the difference; lowering it
     * draws the difference out of the oldest batches. Products with no batches sell
     * from stock_quantity directly and are left alone. stock_quantity itself is not
     * touched — the caller has already set it to $targetQuantity.
     *
     * Returns every batch it changed, for the stock adjustment log.
     *
     * @return list<array{layer_id: int, before: float, after: float}>
     */
    public function reconcileLayersToStock(Product $product, float $targetQuantity, ?int $branchId = null): array
    {
        $changes = [];

        $layers = ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // With stock kept per branch, a branch's stock is only what its batches
        // hold, so a raised count always needs a batch of that branch.
        if ($layers->isEmpty() && $branchId === null) {
            return $changes;
        }

        $diff = round(max(0.0, $targetQuantity) - (float) $layers->sum('quantity_remaining'), 3);

        if ($diff > 0.0005) {
            $product->loadMissing('business');
            $unitCost = round(max(0.0, (float) $product->cost_price), 2);
            $sell = $product->business instanceof Business
                ? $this->resolveSellingUnitPrice($product->business, $product, $unitCost, null)
                : ($product->unit_price !== null ? round((float) $product->unit_price, 2) : null);

            // Raising the count of an opening batch on the same cost and price grows
            // that batch, so editing opening stock 20 -> 30 shows one batch of 30.
            $opening = $layers
                ->filter(fn (ProductStockLayer $l) => $this->isOpeningLayer($l)
                    && $this->samePrice((float) $l->unit_cost, $unitCost)
                    && ($l->selling_unit_price === null || $sell === null
                        ? $l->selling_unit_price === $sell
                        : $this->samePrice((float) $l->selling_unit_price, (float) $sell)))
                ->last();

            if ($opening !== null) {
                $before = (float) $opening->quantity_remaining;
                $opening->quantity_received = round((float) $opening->quantity_received + $diff, 3);
                $opening->quantity_remaining = round($before + $diff, 3);
                $opening->save();

                return [['layer_id' => (int) $opening->id, 'before' => $before, 'after' => (float) $opening->quantity_remaining]];
            }

            $layer = ProductStockLayer::query()->create([
                'business_id' => $product->business_id,
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'goods_receive_note_item_id' => null,
                'quantity_received' => $diff,
                'quantity_remaining' => $diff,
                'unit_cost' => $unitCost,
                'selling_unit_price' => $sell,
                'received_at' => now()->toDateString(),
            ]);

            $this->assignBatchSku($layer, $product);

            return [['layer_id' => (int) $layer->id, 'before' => 0.0, 'after' => $diff]];
        }

        $toRemove = -$diff;
        foreach ($layers as $layer) {
            if ($toRemove <= 0.0005) {
                break;
            }
            $available = (float) $layer->quantity_remaining;
            if ($available <= 0) {
                continue;
            }
            $take = min($toRemove, $available);
            $layer->quantity_remaining = round($available - $take, 3);
            // Lowering an opening batch corrects its count; it was not sold, so it
            // must not show as "Partially used" (e.g. 20 / 30 after 30 -> 20).
            if ($this->isOpeningLayer($layer)) {
                $layer->quantity_received = max(
                    (float) $layer->quantity_remaining,
                    round((float) $layer->quantity_received - $take, 3),
                );
            }
            $layer->save();
            $changes[] = ['layer_id' => (int) $layer->id, 'before' => $available, 'after' => (float) $layer->quantity_remaining];
            $toRemove = round($toRemove - $take, 3);
        }

        return $changes;
    }

    /**
     * Batches copy the product's selling price when received, and the POS sells at the
     * batch's price. So a new product price has to reach the in-stock batches still on
     * the old one, or the POS never sees it. Batches on any other price keep it.
     */
    public function moveBatchesToProductPrice(Product $product, float $oldPrice): void
    {
        $price = (float) $product->unit_price;
        if ($this->samePrice($price, $oldPrice)) {
            return;
        }

        foreach ($this->batchesFollowingProductPrice($product) as $layer) {
            if ($this->samePrice((float) $layer->selling_unit_price, $oldPrice)) {
                $this->updateSellingPrice($layer, $price);
            }
        }
    }

    /**
     * In-stock batches the POS will sell at something other than the product's price.
     *
     * @return EloquentCollection<int, ProductStockLayer>
     */
    public function batchesOnOtherPrice(Product $product): EloquentCollection
    {
        return $this->batchesFollowingProductPrice($product)
            ->reject(fn (ProductStockLayer $layer) => $this->samePrice((float) $layer->selling_unit_price, (float) $product->unit_price))
            ->values();
    }

    /**
     * None when the product has no price (0 counts as unset, see defaultSellingUnitPrice())
     * or uses linked dynamic pricing, whose batches always sell at 1.00. A batch with no
     * price of its own already sells at the product's.
     *
     * @return EloquentCollection<int, ProductStockLayer>
     */
    private function batchesFollowingProductPrice(Product $product): EloquentCollection
    {
        if ((float) $product->unit_price <= 0 || ($product->is_dynamic_pricing && $product->dynamic_price_qty_linked)) {
            return new EloquentCollection;
        }

        return ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id)
            ->where('quantity_remaining', '>', 0)
            ->whereNotNull('selling_unit_price')
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();
    }

    private function samePrice(float $a, float $b): bool
    {
        return abs($a - $b) < 0.005;
    }

    public function branchStock(Product $product, int $branchId): float
    {
        return (float) ProductStockLayer::query()
            ->where('product_id', $product->id)
            ->where('business_id', $product->business_id)
            ->where('branch_id', $branchId)
            ->sum('quantity_remaining');
    }

    /** Opening stock or a manual stock edit: not from a GRN or a branch transfer. */
    private function isOpeningLayer(ProductStockLayer $layer): bool
    {
        return $layer->goods_receive_note_item_id === null
            && $layer->getAttribute('stock_transfer_line_id') === null;
    }

    public function updateCostPrice(ProductStockLayer $layer, float $unitCost): ProductStockLayer
    {
        $layer->unit_cost = round(max(0, $unitCost), 2);
        $layer->save();

        return $layer->refresh();
    }

    public function updateWholesalePrice(ProductStockLayer $layer, ?float $wholesaleUnitPrice): ProductStockLayer
    {
        $layer->wholesale_unit_price = $wholesaleUnitPrice !== null ? round(max(0, $wholesaleUnitPrice), 2) : null;
        $layer->save();

        return $layer->refresh();
    }

    public function updateBarcode(ProductStockLayer $layer, ?string $batchSku): ProductStockLayer
    {
        $layer->batch_sku = ($batchSku !== null && $batchSku !== '') ? $batchSku : null;
        $layer->save();

        return $layer->refresh();
    }

    /**
     * @return array{layers_count: int, layers_remaining: float, layers_value_cost: float, layers_value_sell: float}
     */
    public function summarizeForProduct(Product $product): array
    {
        $layers = $this->listForProduct($product);

        $remaining = round((float) $layers->sum(fn (ProductStockLayer $layer) => (float) $layer->quantity_remaining), 3);
        $costValue = round((float) $layers->sum(fn (ProductStockLayer $layer) => (float) $layer->quantity_remaining * (float) $layer->unit_cost), 2);
        $sellValue = round((float) $layers->sum(function (ProductStockLayer $layer) {
            if ($layer->selling_unit_price === null) {
                return 0.0;
            }

            return (float) $layer->quantity_remaining * (float) $layer->selling_unit_price;
        }), 2);

        return [
            'layers_count' => $layers->count(),
            'layers_remaining' => $remaining,
            'layers_value_cost' => $costValue,
            'layers_value_sell' => $sellValue,
        ];
    }
}
