<?php

namespace Modules\Restaurant\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\Reservation;
use Modules\Restaurant\Models\RestaurantTable;

/** When a table is occupied and when it is free: unpaid orders and seated guests both hold it. */
class TableStatusService
{
    public function occupy(int $tableId): void
    {
        RestaurantTable::whereKey($tableId)->where('status', '!=', RestaurantTable::STATUS_INACTIVE)
            ->update(['status' => RestaurantTable::STATUS_OCCUPIED]);
    }

    public function hasUnpaidOrder(int $tableId): bool
    {
        return Order::where('table_id', $tableId)->whereNotIn('status', OrderService::CLOSED_STATUSES)->exists();
    }

    /**
     * Mark the table free, unless another unpaid order is still on it.
     *
     * $paid: the guests paid, so their booking is finished too. Without it (an
     * order was cancelled) seated guests keep the table.
     */
    public function release(int $tableId, bool $paid = false): void
    {
        if ($this->hasUnpaidOrder($tableId)) {
            return;
        }

        if ($paid) {
            $this->seated($tableId)->update(['status' => 'completed']);
        } elseif ($this->seated($tableId)->exists()) {
            return;
        }

        RestaurantTable::whereKey($tableId)->update(['status' => RestaurantTable::STATUS_AVAILABLE]);
    }

    /** An order closed at $closedAt can return to its table: the table is free, or has only orders of the same guests. */
    public function canTakeBack(int $tableId, \DateTimeInterface $closedAt): bool
    {
        $unpaid = Order::where('table_id', $tableId)->whereNotIn('status', OrderService::CLOSED_STATUSES);
        if ((clone $unpaid)->where('created_at', '>', $closedAt)->exists()) {
            return false;
        }

        return $unpaid->exists() || RestaurantTable::whereKey($tableId)->value('status') === RestaurantTable::STATUS_AVAILABLE;
    }

    /** Seated guests changed tables: their booking goes with them. */
    public function moveSeated(int $fromId, int $toId): void
    {
        $this->seated($fromId)->update(['table_id' => $toId]);
    }

    /** Guests at the table now. One nobody closed days ago does not count. */
    private function seated(int $tableId): Builder
    {
        return Reservation::where('table_id', $tableId)->where('status', 'seated')
            ->whereBetween('reserved_at', [now()->subDay(), now()->addDay()]);
    }
}
