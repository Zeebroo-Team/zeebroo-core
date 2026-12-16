<?php

namespace Modules\Product\Services;

use Modules\Product\Models\Product;
use Modules\Product\Models\ProductStockAdjustment;
use Modules\Product\Models\ProductStockLayer;

/**
 * The log of stock counts changed by hand. Sales, GRNs and transfers have their own
 * documents; a typed count or an audit has only this row to say what happened.
 */
class ProductStockAdjustmentService
{
    /**
     * @param  list<array{layer_id: int, before: float, after: float}>  $layerChanges
     */
    public function record(
        Product $product,
        float $before,
        float $after,
        array $layerChanges,
        string $source = ProductStockAdjustment::SOURCE_PRODUCT_EDIT,
        ?string $reason = null,
        ?int $userId = null,
        ?int $branchId = null,
        ?int $stockAuditId = null,
    ): ?ProductStockAdjustment {
        $change = round($after - $before, 3);
        if (abs($change) < 0.0005) {
            return null;
        }

        $reason = $reason !== null ? trim($reason) : null;

        return ProductStockAdjustment::query()->create([
            'business_id' => $product->business_id,
            'product_id' => $product->id,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'source' => $source,
            'stock_audit_id' => $stockAuditId,
            'quantity_before' => round($before, 3),
            'quantity_after' => round($after, 3),
            'quantity_change' => $change,
            'reason' => $reason !== '' && $reason !== null ? mb_substr($reason, 0, 255) : null,
            'layer_changes' => $layerChanges ?: null,
        ]);
    }

    /**
     * Newest first, for the product's Stock tab. Each touched batch is named the way
     * the Stock Receive History names it (GRN number, transfer number or batch SKU).
     *
     * @param  list<int>  $productIds
     * @return list<array<string, mixed>>
     */
    public function historyFor(int $businessId, array $productIds, ?int $branchId = null, int $limit = 50): array
    {
        $rows = ProductStockAdjustment::query()
            ->where('business_id', $businessId)
            ->whereIn('product_id', $productIds ?: [0])
            ->when($branchId !== null, fn ($q) => $q->where(fn ($w) => $w->where('branch_id', $branchId)->orWhereNull('branch_id')))
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $layerIds = $rows->flatMap(fn (ProductStockAdjustment $a) => collect($a->layer_changes ?? [])->pluck('layer_id'))
            ->filter()->unique()->values()->all();

        $labels = ProductStockLayer::query()
            ->whereIn('id', $layerIds ?: [0])
            ->with(['goodsReceiveNoteItem.goodsReceiveNote', 'stockTransferLine.transfer'])
            ->get()
            ->mapWithKeys(fn (ProductStockLayer $l) => [$l->id => [
                'label' => $l->goodsReceiveNoteItem?->goodsReceiveNote?->grn_number
                    ?? $l->stockTransferLine?->transfer?->transfer_number
                    ?? $l->batch_sku
                    ?? ('Batch #'.$l->id),
                'source_type' => $l->goods_receive_note_item_id !== null
                    ? 'grn'
                    : ($l->getAttribute('stock_transfer_line_id') !== null ? 'transfer' : 'opening'),
            ]]);

        return $rows->map(fn (ProductStockAdjustment $a) => [
            'id' => (int) $a->id,
            'product_id' => (int) $a->product_id,
            'source' => $a->source,
            'stock_audit_id' => $a->stock_audit_id !== null ? (int) $a->stock_audit_id : null,
            'quantity_before' => (float) $a->quantity_before,
            'quantity_after' => (float) $a->quantity_after,
            'quantity_change' => (float) $a->quantity_change,
            'reason' => $a->reason,
            'user_name' => $a->user?->name,
            'created_at' => $a->created_at?->toIso8601String(),
            'layers' => collect($a->layer_changes ?? [])->map(fn ($c) => [
                'layer_id' => (int) $c['layer_id'],
                'label' => $labels[$c['layer_id']]['label'] ?? ('Batch #'.$c['layer_id']),
                'source_type' => $labels[$c['layer_id']]['source_type'] ?? null,
                'before' => (float) $c['before'],
                'after' => (float) $c['after'],
            ])->values()->all(),
        ])->values()->all();
    }
}
