<?php

namespace Modules\Developers\Observers;

use Modules\Developers\Support\StockLevelEvents;
use Modules\Product\Models\Product;

/**
 * Every stock change saved through the Product model (sales, offline sales
 * syncing up, GRNs, stock layers, job orders, audits) passes here, so the
 * stock.low / stock.out events need no call in each service.
 */
class ProductStockObserver
{
    public function updated(Product $product): void
    {
        if (! $product->wasChanged('stock_quantity')) {
            return;
        }

        try {
            StockLevelEvents::changed(
                $product,
                (float) $product->getOriginal('stock_quantity'),
                (float) $product->stock_quantity,
            );
        } catch (\Throwable) {
            // A webhook problem must never break the save that changed the stock.
        }
    }
}
