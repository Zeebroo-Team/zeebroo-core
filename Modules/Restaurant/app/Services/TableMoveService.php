<?php

namespace Modules\Restaurant\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderPayment;
use Modules\Restaurant\Models\RestaurantTable;

/** Guests change tables: their unpaid orders and their booking go along. */
class TableMoveService
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly TableStatusService $tables,
    ) {}

    /**
     * Move the unpaid orders of one table to another.
     *
     * $merge: false = the other table must be free, true = its guests share one
     * bill from now on. Anything else means the screen that asked is out of date.
     *
     * @return Collection<int, Order> the orders that moved
     */
    public function move(RestaurantTable $from, RestaurantTable $to, bool $merge): Collection
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_table_id' => 'Choose another table.']);
        }

        return DB::transaction(function () use ($from, $to, $merge) {
            // Always locked in the same order, so two moves at once can't block each other.
            RestaurantTable::whereKey([$from->id, $to->id])->orderBy('id')->lockForUpdate()->get();
            $from->refresh();
            $to->refresh();

            $moving = $this->unpaidOrders($from);
            $there  = $this->unpaidOrders($to);

            if ($moving->isEmpty()) {
                throw ValidationException::withMessages(['table' => "{$from->name} has no open order any more."]);
            }
            if ($to->status === RestaurantTable::STATUS_INACTIVE) {
                throw ValidationException::withMessages(['to_table_id' => "{$to->name} is not in use."]);
            }
            $taken = $there->isNotEmpty() || $to->status === RestaurantTable::STATUS_OCCUPIED;
            if ($taken !== $merge) {
                throw ValidationException::withMessages(['to_table_id' => $taken
                    ? "{$to->name} was taken a moment ago. Choose again."
                    : "{$to->name} is free now. Choose again."]);
            }
            $this->assertNothingPaid($moving, $from);
            $this->assertNothingPaid($there, $to);

            foreach ($moving as $order) {
                $order->update(['table_id' => $to->id]);
            }
            // One bill has one answer for "service charge removed": the bill they join decides.
            if ($there->isNotEmpty()) {
                $waived = $there->contains(fn (Order $o) => $o->service_charge_waived);
                foreach ($there->concat($moving) as $order) {
                    if ((bool) $order->service_charge_waived !== $waived) {
                        $this->orders->setServiceChargeWaived($order, $waived);
                    }
                }
            }

            $this->tables->moveSeated($from->id, $to->id);
            $this->tables->occupy($to->id);
            $this->tables->release($from->id);

            return $moving->each->refresh();
        });
    }

    private function unpaidOrders(RestaurantTable $table): Collection
    {
        return Order::where('business_id', $table->business_id)->where('table_id', $table->id)
            ->whereNotIn('status', OrderService::CLOSED_STATUSES)
            ->orderBy('id')->lockForUpdate()->get();
    }

    private function assertNothingPaid(Collection $orders, RestaurantTable $table): void
    {
        if (OrderPayment::whereIn('order_id', $orders->modelKeys())->exists()) {
            throw ValidationException::withMessages([
                'table' => "Part of the bill of {$table->name} is already paid, so it can't be moved or merged.",
            ]);
        }
    }
}
