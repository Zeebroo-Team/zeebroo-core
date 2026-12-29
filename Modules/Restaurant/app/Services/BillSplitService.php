<?php

namespace Modules\Restaurant\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Sale;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Models\OrderPayment;

/**
 * Split bills. A bill is the unpaid orders of one tab (a table can have
 * several). Each part a guest pays becomes its own POS sale:
 *
 *  - by amount: an even share ("Split evenly"), taken from the oldest order first;
 *  - by items: chosen dish quantities plus their share of the service charge,
 *    tax and fees. The part that pays an order's last dish pays exactly what
 *    is left, so rounding never leaves a cent behind.
 *
 * An order is closed (paid, table freed) once its parts add up to its total.
 */
class BillSplitService
{
    private const CENT = 0.005;

    public function __construct(private readonly OrderService $orders) {}

    /**
     * @param  list<int>  $orderIds
     * @param  array{mode: string, amount?: float, items?: list<array{order_item_id: int, quantity: int}>, label?: ?string}  $part
     * @return array{sale: Sale, amount: float, balance: float, closed_order_ids: list<int>}
     */
    public function payPart(
        Business $business,
        User $user,
        array $orderIds,
        array $part,
        string $paymentMethod,
        ?float $amountTendered = null,
        ?int $creditAccountId = null,
    ): array {
        return DB::transaction(function () use ($business, $user, $orderIds, $part, $paymentMethod, $amountTendered, $creditAccountId) {
            $orders = $this->lockBill($business, $orderIds);
            $orders->each(fn (Order $o) => $this->orders->assertMethodFits($o, $paymentMethod));

            $balance = round($orders->sum(fn (Order $o) => $o->balance()), 2);
            if ($balance < self::CENT) {
                throw ValidationException::withMessages(['order' => 'This bill is already paid.']);
            }

            [$shares, $lines, $label] = $part['mode'] === OrderPayment::MODE_ITEMS
                ? $this->itemShares($orders, $part['items'] ?? [])
                : $this->amountShares($orders, (float) ($part['amount'] ?? 0), $balance, $part['label'] ?? null);

            $total = round(array_sum(array_column($shares, 'amount')), 2);
            $numbers = $orders->pluck('order_number')->implode(', ');
            $sale = $this->orders->recordSale(
                $business, $user, $paymentMethod, $amountTendered, $creditAccountId,
                $total, "Restaurant Order #{$numbers} - {$label}", $lines,
            );

            $closed = [];
            foreach ($orders as $order) {
                $share = $shares[$order->id] ?? null;
                if ($share && $share['amount'] > 0) {
                    $order->payments()->create([
                        'business_id' => $business->id,
                        'sale_id'     => $sale->id,
                        'payment_method' => $paymentMethod,
                        'amount'      => $share['amount'],
                        'mode'        => $part['mode'] === OrderPayment::MODE_ITEMS ? OrderPayment::MODE_ITEMS : OrderPayment::MODE_AMOUNT,
                        'items'       => $share['items'] ?: null,
                    ]);
                    $order->load('payments');
                }
                if ($order->balance() < self::CENT) {
                    $this->orders->markPaid($order, $sale->id);
                    $closed[] = (int) $order->id;
                }
            }
            // After markPaid, which freezes the food cost of an order closed by this part
            $this->orders->fillFoodCosts($sale, $lines);

            return [
                'sale'             => $sale,
                'amount'           => $total,
                'balance'          => round(max(0, $balance - $total), 2),
                'closed_order_ids' => $closed,
            ];
        });
    }

    /** @return Collection<int, Order> the bill's orders, locked, oldest first */
    private function lockBill(Business $business, array $orderIds): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $orderIds)));

        $orders = Order::where('business_id', $business->id)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($ids === [] || $orders->count() !== count($ids)) {
            throw ValidationException::withMessages(['order' => 'Some orders on this bill were not found.']);
        }

        foreach ($orders as $order) {
            if ($order->status === Order::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['order' => "Order {$order->order_number} was cancelled."]);
            }
            if ($order->status === Order::STATUS_PAID) {
                throw ValidationException::withMessages(['order' => "Order {$order->order_number} is already paid."]);
            }
        }

        return $orders->load(['items', 'payments']);
    }

    /** An even share, taken from the oldest order first. */
    private function amountShares(Collection $orders, float $amount, float $balance, ?string $label): array
    {
        $amount = round($amount, 2);
        if ($amount < 0.01) {
            throw ValidationException::withMessages(['amount' => 'Enter the amount for this part.']);
        }
        if ($amount > $balance + self::CENT) {
            throw ValidationException::withMessages(['amount' => 'This part is more than what is left on the bill.']);
        }
        $amount = min($amount, $balance);

        $shares = [];
        $left = $amount;
        foreach ($orders as $order) {
            $take = round(min($left, $order->balance()), 2);
            if ($take > 0) {
                $shares[$order->id] = ['amount' => $take, 'items' => []];
                $left = round($left - $take, 2);
            }
        }

        $label = trim(mb_substr((string) $label, 0, 60)) ?: 'Bill share';

        return [$shares, [[$label, 1, $amount, $amount]], $label];
    }

    /** Chosen dishes, each order's part priced with its share of the charges. */
    private function itemShares(Collection $orders, array $picked): array
    {
        if ($orders->contains(fn (Order $o) => $o->payments->contains('mode', OrderPayment::MODE_AMOUNT))) {
            throw ValidationException::withMessages([
                'items' => 'This bill was split evenly, so pay the rest by amount too.',
            ]);
        }

        /** @var array<int, OrderItem> $byId */
        $byId = [];
        foreach ($orders as $order) {
            // A combo is paid as one line: its dishes have no price
            foreach ($order->items->whereNull('combo_parent_id') as $item) {
                $byId[$item->id] = $item;
            }
        }

        $want = [];
        foreach ($picked as $row) {
            $id  = (int) ($row['order_item_id'] ?? 0);
            $qty = (int) ($row['quantity'] ?? 0);
            if ($qty < 1) {
                continue;
            }
            if (! isset($byId[$id])) {
                throw ValidationException::withMessages(['items' => 'An item on this part is not on the bill.']);
            }
            $want[$id] = ($want[$id] ?? 0) + $qty;
        }
        if ($want === []) {
            throw ValidationException::withMessages(['items' => 'Choose the items for this part.']);
        }

        $shares = [];
        $lines  = [];
        foreach ($orders as $order) {
            $paidQty = $order->paidQuantities();
            $mine    = array_intersect_key($want, $order->items->keyBy('id')->all());
            if ($mine === []) {
                continue;
            }

            $itemsSub = 0.0;
            $rows     = [];
            foreach ($mine as $id => $qty) {
                $item = $byId[$id];
                $left = (int) $item->quantity - ($paidQty[$id] ?? 0);
                if ($qty > $left) {
                    throw ValidationException::withMessages([
                        'items' => $left > 0
                            ? "Only {$left} x {$item->name} is left to pay."
                            : "{$item->name} is already paid.",
                    ]);
                }
                $lineTotal = round((float) $item->unit_price * $qty, 2);
                $itemsSub += $lineTotal;
                $rows[]   = ['order_item_id' => $id, 'quantity' => $qty];
                $lines[]  = [$item->displayName(), $qty, (float) $item->unit_price, $lineTotal, $item];
            }
            $itemsSub = round($itemsSub, 2);

            // Last dishes of this order: pay exactly what is left on it.
            $allPaid = $order->items->whereNull('combo_parent_id')->every(
                fn (OrderItem $i) => ($paidQty[$i->id] ?? 0) + ($mine[$i->id] ?? 0) >= (int) $i->quantity
            );
            $subtotal = (float) $order->subtotal;
            $amount   = $allPaid
                ? $order->balance()
                : round($subtotal > 0 ? $itemsSub * (float) $order->total / $subtotal : $itemsSub, 2);
            $amount = min($amount, $order->balance());

            $extra = round($amount - $itemsSub, 2);
            if (abs($extra) >= 0.01) {
                $label   = $extra > 0 ? 'Service charge, tax and fees (share)' : 'Discount (share)';
                $lines[] = [$label, 1, $extra, $extra, 0.0];
            }

            $shares[$order->id] = ['amount' => $amount, 'items' => $rows];
        }

        return [$shares, $lines, 'Split by item'];
    }
}
