<?php

namespace Modules\Developers\Support;

use Illuminate\Support\Facades\DB;
use Modules\Product\Models\Product;

/**
 * stock.low / stock.out: fired once when a product's stock crosses the
 * limit going down, not on every sale below it. Refilled above the limit
 * and dropping again fires again. Sent only after the save is committed,
 * so a sale that is rolled back sends nothing.
 */
class StockLevelEvents
{
    /** 5 or fewer is low: the same limit as the low-stock bell notification. */
    public const THRESHOLD = 5;

    /** The event a change from $before to $after crosses into, or null. */
    public static function eventFor(float $before, float $after): ?string
    {
        if ($after >= $before) {
            return null;
        }
        if ($after <= 0 && $before > 0) {
            return 'stock.out';
        }
        if ($after <= self::THRESHOLD && $after > 0 && $before > self::THRESHOLD) {
            return 'stock.low';
        }

        return null;
    }

    public static function changed(Product $product, float $before, float $after): void
    {
        $event = self::eventFor($before, $after);
        if ($event === null || ! $product->business_id) {
            return;
        }

        $payload = [
            'product' => [
                'id'                => (int) $product->id,
                'name'              => (string) $product->name,
                'sku'               => $product->sku,
                'branch_id'         => $product->branch_id !== null ? (int) $product->branch_id : null,
                'parent_product_id' => $product->parent_product_id !== null ? (int) $product->parent_product_id : null,
            ],
            'stock' => [
                'qty_before' => round($before, 3),
                'qty_after'  => round($after, 3),
                'threshold'  => self::THRESHOLD,
            ],
        ];
        try {
            $business = $product->business;

            // Runs now when no transaction is open
            DB::afterCommit(fn () => BusinessEvent::fire($event, $business, $payload));
        } catch (\Throwable) {
            // Never break the stock change itself (also called from the automation runner).
        }
    }
}
