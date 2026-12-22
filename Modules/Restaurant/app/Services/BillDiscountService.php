<?php

namespace Modules\Restaurant\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderPayment;

/**
 * A discount on a whole bill (the unpaid orders of one tab). Each order keeps
 * its part: a % applies to every order, an amount is shared by dish sales.
 * Service charge and tax are worked out on what is left (OrderService::recalculate).
 */
class BillDiscountService
{
    public const PERCENT = 'percent';
    public const AMOUNT  = 'amount';

    public function __construct(private readonly OrderService $orders) {}

    /**
     * @param  list<int>  $orderIds
     * @param  ?array{type: string, value: float, reason: string}  $discount  null = take it off
     * @return Collection<int, Order>
     */
    public function apply(Business $business, array $orderIds, ?array $discount, ?Model $by): Collection
    {
        return DB::transaction(function () use ($business, $orderIds, $discount, $by) {
            $ids    = array_values(array_unique(array_map('intval', $orderIds)));
            $orders = Order::where('business_id', $business->id)->whereIn('id', $ids)
                ->whereNotIn('status', OrderService::CLOSED_STATUSES)
                ->orderBy('id')->lockForUpdate()->get();

            if ($ids === [] || $orders->count() !== count($ids)) {
                throw ValidationException::withMessages(['order_ids' => 'This bill changed on another screen. Open it again.']);
            }
            if (OrderPayment::whereIn('order_id', $ids)->exists()) {
                throw ValidationException::withMessages(['order_ids' => 'Part of this bill is already paid, so the discount can no longer change.']);
            }

            $shares = $discount ? $this->shares($orders, $discount) : [];
            foreach ($orders as $order) {
                $this->orders->setDiscount($order, $discount ? [
                    'type'   => $discount['type'],
                    'value'  => $shares[$order->id],
                    'reason' => mb_substr(trim($discount['reason']), 0, 255),
                ] : null, $by);
            }

            return $orders->each->refresh();
        });
    }

    /** @return array<int, float> order id => % or its share of the amount */
    private function shares(Collection $orders, array $discount): array
    {
        $value = round((float) $discount['value'], 2);
        if ($value <= 0) {
            throw ValidationException::withMessages(['value' => 'Enter the discount.']);
        }
        if ($discount['type'] === self::PERCENT) {
            if ($value > 100) {
                throw ValidationException::withMessages(['value' => 'A discount can be at most 100%.']);
            }

            return $orders->mapWithKeys(fn (Order $o) => [$o->id => $value])->all();
        }

        $subtotal = round((float) $orders->sum('subtotal'), 2);
        if ($value > $subtotal + 0.005) {
            throw ValidationException::withMessages(['value' => 'The discount is more than the dishes on this bill (' . number_format($subtotal, 2) . ').']);
        }

        // By each order's dish sales; the last one takes what rounding left over.
        $shares = [];
        $left   = $value;
        foreach ($orders->values() as $i => $order) {
            $share = $i === $orders->count() - 1
                ? $left
                : round($subtotal > 0 ? $value * (float) $order->subtotal / $subtotal : 0, 2);
            $shares[$order->id] = max(0, round($share, 2));
            $left = round($left - $shares[$order->id], 2);
        }

        return $shares;
    }
}
