<?php

namespace Modules\Restaurant\Services;

use Modules\Business\Models\Business;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;

/**
 * Each kitchen station (Grill, Bar, Pastry) moves its own dishes along. The
 * order follows: preparing once any station starts, ready once every station
 * is ready, served once all of it went out.
 */
class StationStatusService
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly KitchenDisplayService $kitchen,
    ) {}

    /**
     * Move one station's part of an order to $status, the next step only.
     * False when that is not the next step any more (another screen pressed it
     * first) or the station has nothing on this order.
     */
    public function set(Business $business, Order $order, string $stationId, string $status): bool
    {
        $rank = OrderService::itemRank($status);
        if ($rank < 1) {
            return false;
        }

        return DB::transaction(function () use ($business, $order, $stationId, $status, $rank) {
            Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $order->refresh();
            if (! in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_PREPARING, Order::STATUS_READY], true)) {
                return false;
            }

            $items = $this->stationItems($business, $order, $stationId);
            if ($items->isEmpty()) {
                return false;
            }
            $now = $items->min(fn (OrderItem $i) => OrderService::itemRank($i->status));
            if ($rank !== $now + 1) {
                return false;
            }

            foreach ($items as $item) {
                if (OrderService::itemRank($item->status) < $rank) {
                    $item->update(['status' => $status]);
                }
            }
            $this->orders->followItems($order);

            return true;
        });
    }

    /** @return Collection<int, OrderItem> the station's dishes on the order (removed ones left out) */
    private function stationItems(Business $business, Order $order, string $stationId): Collection
    {
        $items = $order->items()->get()->filter(fn (OrderItem $i) => $i->status !== 'cancelled');
        $ids   = $items->pluck('menu_item_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $map   = $this->kitchen->itemStations($business, $ids);
        $first = $this->kitchen->firstStationId($business);

        return $items
            ->filter(fn (OrderItem $i) => ($map[(int) $i->menu_item_id] ?? $first) === $stationId)
            ->values();
    }
}
