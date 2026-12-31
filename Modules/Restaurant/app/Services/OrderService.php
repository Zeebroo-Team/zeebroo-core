<?php

namespace Modules\Restaurant\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Developers\Support\BusinessEvent;
use Modules\Hotel\Services\HotelRestaurantService;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\SaleItem;
use Modules\Pos\Services\SalePaymentSettlementService;
use Modules\Pos\Services\SaleService;
use Modules\Pos\Services\SaleStockConsumptionService;
use Modules\Product\Models\Product;
use Modules\Restaurant\Models\ItemRemoval;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Models\OrderPayment;

class OrderService
{
    /** Statuses where the bill is settled and the order no longer holds a table. */
    public const CLOSED_STATUSES = [Order::STATUS_PAID, Order::STATUS_CANCELLED];

    /** The kitchen steps of a dish and of an order, in order. */
    public const KITCHEN_FLOW = ['pending', 'preparing', 'ready', 'served'];

    public function __construct(
        private readonly SaleStockConsumptionService $stockConsumption,
        private readonly IngredientStockService $ingredients,
        private readonly RestaurantSettingsService $settings,
        private readonly OutsourceStockService $outsourced,
    ) {}

    public function listForBusiness(Business $business, string $status = 'all', string $type = 'all'): LengthAwarePaginator
    {
        $query = Order::where('business_id', $business->id)->with(['table', 'items', 'payments']);

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($type !== 'all') {
            $query->where('order_type', $type);
        }

        return $query->latest()->paginate(30);
    }

    public function create(Business $business, array $data): Order
    {
        $order = DB::transaction(function () use ($business, $data) {
            // Lock the business row so two tills can't take the same order number.
            Business::whereKey($business->id)->lockForUpdate()->first();

            $room  = $this->roomFields($business, $data);
            $order = Order::create([
                'business_id'     => $business->id,
                'table_id'        => $data['table_id'] ?? null,
                'bill_order_id'   => $this->billFor($business, $data),
                'order_number'    => $this->generateOrderNumber($business),
                'order_type'      => $data['order_type'],
                'customer_name'   => $data['customer_name'] ?? null,
                'customer_phone'  => $data['customer_phone'] ?? null,
                ...$room,
                ...$this->deliveryFields($data['order_type'], $data),
                ...$this->serviceFields($business, $data),
                ...$this->settings->snapshotFor($business, $data['order_type']),
                'service_charge_waived' => (bool) ($data['service_charge_waived'] ?? false),
                'notes'           => $data['notes'] ?? null,
                'status'          => Order::STATUS_PENDING,
                'subtotal'        => 0,
                'discount_amount' => 0,
                'total'           => 0,
                ...$this->billPercent($business, $data),
            ]);

            foreach ($data['items'] ?? [] as $line) {
                if (empty($line['name']) || (float) ($line['unit_price'] ?? 0) <= 0) {
                    continue;
                }
                $this->createItem($order, $line);
            }

            if (! empty($data['discount'])) {
                // Given before the first send: this order is the whole bill
                $d = $data['discount'];
                $value = $d['type'] === BillDiscountService::PERCENT ? min(100.0, (float) $d['value']) : (float) $d['value'];
                $this->setDiscount($order, ['type' => $d['type'], 'value' => round($value, 2), 'reason' => $d['reason']], $data['discount_by'] ?? null);
            } else {
                $this->recalculate($order);
            }

            // Only Inventory products (no food): nothing for the kitchen, it is served now
            $this->followItems($order);

            if ($order->table_id) {
                app(TableStatusService::class)->occupy((int) $order->table_id);
            }

            return $order;
        });

        $this->fireOrder('restaurant.order.created', $order);

        return $order;
    }

    /**
     * The bill a follow-up order goes on: always the first order's id, so every
     * order of a bill points at the same one. Null when that bill was closed in
     * the meantime (paid on another till, or this till was offline): the food is
     * still made, on a bill of its own.
     */
    private function billFor(Business $business, array $data): ?int
    {
        if (empty($data['bill_order_id']) || ! empty($data['table_id'])) {
            return null;
        }

        $linked = Order::where('business_id', $business->id)
            ->where('order_type', $data['order_type'])
            ->when($data['order_type'] === Order::ROOM_SERVICE, fn ($q) => $q->where('hotel_stay_id', (int) ($data['stay_id'] ?? 0)))
            ->find((int) $data['bill_order_id']);
        if (! $linked) {
            return null;
        }

        $billId = (int) ($linked->bill_order_id ?? $linked->id);
        $open   = Order::where('business_id', $business->id)
            ->onBill($billId)
            ->whereNotIn('status', self::CLOSED_STATUSES)
            ->lockForUpdate()
            ->exists();

        return $open ? $billId : null;
    }

    /**
     * Dishes sent later to a bill with a % discount get the same %. An amount
     * stays where it was given.
     */
    private function billPercent(Business $business, array $data): array
    {
        $query = Order::where('business_id', $business->id)->whereNotIn('status', self::CLOSED_STATUSES)
            ->where('discount_type', BillDiscountService::PERCENT);
        if (! empty($data['table_id'])) {
            $query->where('table_id', (int) $data['table_id']);
        } elseif ($billId = $this->billFor($business, $data)) {
            $query->onBill($billId);
        } else {
            return [];
        }
        $with = $query->latest('id')->first();

        return $with ? $with->only(['discount_type', 'discount_value', 'discount_reason', 'discount_by_type', 'discount_by_id', 'discount_by_name', 'discounted_at']) : [];
    }

    /**
     * Give this order its part of a bill discount, or take it off (null).
     * Call inside a transaction, the order locked (BillDiscountService).
     *
     * @param  ?array{type: string, value: float, reason: string}  $discount
     */
    public function setDiscount(Order $order, ?array $discount, ?Model $by): void
    {
        $this->assertOpen($order);
        $order->update($discount ? [
            'discount_type'    => $discount['type'],
            'discount_value'   => $discount['value'],
            'discount_reason'  => $discount['reason'],
            'discount_by_type' => $by?->getMorphClass(),
            'discount_by_id'   => $by?->getKey(),
            'discount_by_name' => $by?->name,
            'discounted_at'    => now(),
        ] : [
            'discount_type' => null, 'discount_value' => null, 'discount_reason' => null, 'discount_amount' => 0,
            'discount_by_type' => null, 'discount_by_id' => null, 'discount_by_name' => null, 'discounted_at' => null,
        ]);
        $this->recalculate($order);
    }

    /** "10%" or "" for an amount, for bill lines. */
    public function discountLabel(Order $order): string
    {
        $pct = $order->discount_type === BillDiscountService::PERCENT ? ' (' . $this->pct($order->discount_value) . ')' : '';

        return 'Discount' . $pct . ($order->discount_reason ? ' - ' . $order->discount_reason : '');
    }

    public function addItem(Order $order, array $itemData): OrderItem
    {
        $this->assertOpen($order);

        return DB::transaction(function () use ($order, $itemData) {
            $item = $this->createItem($order, $itemData);
            $this->recalculate($order);

            return $item;
        });
    }

    /** Change the address, fee or rider of an unpaid delivery order. */
    public function updateDelivery(Order $order, array $data): Order
    {
        $this->assertOpen($order);

        if ($order->order_type !== 'delivery') {
            throw ValidationException::withMessages(['order' => "Order {$order->order_number} is not a delivery order."]);
        }

        return DB::transaction(function () use ($order, $data) {
            $fields = $this->deliveryFields('delivery', array_merge([
                'delivery_address' => $order->delivery_address,
                'delivery_fee'     => $order->delivery_fee,
                'rider_name'       => $order->rider_name,
            ], $data));
            if (array_key_exists('delivery_ref', $data))   $fields['delivery_ref']   = trim((string) $data['delivery_ref']) ?: null;
            if (array_key_exists('customer_name', $data))  $fields['customer_name']  = $data['customer_name'];
            if (array_key_exists('customer_phone', $data)) $fields['customer_phone'] = $data['customer_phone'];
            if (round((float) $fields['delivery_fee'], 2) !== round((float) $order->delivery_fee, 2)) {
                $this->assertNothingPaid($order, 'change the delivery fee');
            }

            $order->update($fields);
            $this->recalculate($order);

            return $order->refresh();
        });
    }

    /** Has the kitchen started this dish (or its order)? Then removing it needs a reason. */
    public function kitchenStarted(Order $order, OrderItem $item): bool
    {
        // An Inventory product (a soda bottle) or an outsourced dish the kitchen
        // never sees is not cooked: it just goes back into stock
        if ($item->product_id || $item->no_kitchen) {
            return false;
        }

        return $order->status !== Order::STATUS_PENDING || ! in_array($item->status, [null, 'pending'], true);
    }

    /**
     * Take a dish, or some of its quantity, off an unpaid order. Packaged stock
     * goes back; ingredients follow the same rule as cancel(). Who, when and why
     * are kept in ItemRemoval.
     *
     * @param  array{quantity?: ?int, reason?: ?string, food_made?: ?bool, by?: ?Model, require_reason?: bool}  $opts
     *         quantity: null = all of it. food_made: null = nobody was asked.
     */
    public function removeItem(Order $order, OrderItem $item, array $opts = []): ItemRemoval
    {
        return DB::transaction(function () use ($order, $item, $opts) {
            $this->lockFresh($order);
            $this->assertOpen($order);
            $this->assertNothingPaid($order, 'remove items', wholeBill: true);

            // Another screen may have removed it, or some of it, a moment ago.
            $item = $order->items()->whereKey($item->getKey())->lockForUpdate()->first();
            if (! $item) {
                throw ValidationException::withMessages(['item' => 'This item was already removed.']);
            }
            if ($item->combo_parent_id) {
                throw ValidationException::withMessages(['item' => 'This dish is part of a combo. Take off the whole combo instead.']);
            }
            $parts = $order->items()->where('combo_parent_id', $item->id)->lockForUpdate()->get();
            $qty = (int) ($opts['quantity'] ?? $item->quantity);
            if ($qty < 1 || $qty > $item->quantity) {
                throw ValidationException::withMessages(['quantity' => "Only {$item->quantity} x {$item->name} is on this order."]);
            }

            $started = $this->kitchenStarted($order, $item);
            $reason  = trim((string) ($opts['reason'] ?? '')) ?: null;
            $made    = $opts['food_made'] ?? null;
            if ($started && ($opts['require_reason'] ?? false)) {
                if ($reason === null) {
                    throw ValidationException::withMessages(['reason' => 'The kitchen has started this order. Choose a reason.']);
                }
                if ($made === null) {
                    throw ValidationException::withMessages(['food_made' => 'Was the food already made?']);
                }
            }
            $made = $started && ($made ?? in_array($order->status, [Order::STATUS_READY, Order::STATUS_SERVED], true));

            $by      = $opts['by'] ?? null;
            $removal = ItemRemoval::create([
                'business_id'     => $order->business_id,
                'order_id'        => $order->id,
                'menu_item_id'    => $item->menu_item_id,
                'name'            => mb_substr($item->displayName(), 0, 255),
                'quantity'        => $qty,
                'unit_price'      => $item->unit_price,
                'order_status'    => $order->status,
                'food_made'       => $made,
                'reason'          => $reason === null ? null : mb_substr($reason, 0, 255),
                'removed_by_type' => $by?->getMorphClass(),
                'removed_by_id'   => $by?->getKey(),
                'removed_by_name' => $by?->name,
            ]);

            foreach ([$item, ...$parts] as $line) {
                if ($line->product_id) {
                    continue; // no recipe: its stock comes back below
                }
                if ($order->status === Order::STATUS_SERVED) {
                    $this->ingredients->restoreForItem($order, $line, min($qty, $line->quantity), $made);
                } elseif ($made) {
                    $this->ingredients->wasteForItem($order, $line, min($qty, $line->quantity));
                }
            }
            $allocations = $this->restoreItemStock($item, $qty);

            foreach ([...$parts, $item] as $line) {
                $batches = $this->outsourced->giveBack($order, $line, min($qty, $line->quantity), $made, "{$qty} x {$line->name} removed");
                if ($qty < $line->quantity) {
                    $left = $line->quantity - $qty;
                    $line->update([
                        'quantity'  => $left,
                        'food_cost' => $line->food_cost === null ? null : round((float) $line->food_cost * $left / $line->quantity, 4),
                    ] + ($line->is($item) ? ['stock_allocations' => $allocations] : [])
                      + ($line->outsource_batches ? ['outsource_batches' => $batches] : []));
                } else {
                    $line->delete();
                }
            }

            if ($order->items()->count() === 0) {
                // Nothing left: cancel rather than delete, so the order stays on record.
                $this->markCancelled($order, $made);
            } else {
                $this->recalculate($order);
            }

            return $removal;
        });
    }

    /** @param ?bool $foodMade only for a cancel, see cancel() */
    public function transitionStatus(Order $order, string $newStatus, ?bool $foodMade = null): bool
    {
        if (! $order->canTransitionTo($newStatus)) {
            return false;
        }

        if ($newStatus === Order::STATUS_CANCELLED) {
            $this->cancel($order, $foodMade);

            return true;
        }

        $changed = DB::transaction(function () use ($order, $newStatus) {
            // Two screens can press the same button: only the first one counts.
            $this->lockFresh($order);
            if (! $order->canTransitionTo($newStatus)) {
                return false;
            }

            $order->update(['status' => $newStatus]);
            $this->raiseItems($order, $newStatus);

            if ($newStatus === Order::STATUS_SERVED) {
                $this->ingredients->deductForOrder($order);
            }

            if (in_array($newStatus, self::CLOSED_STATUSES, true)) {
                $this->releaseTable($order->table_id, $newStatus === Order::STATUS_PAID);
            }

            return true;
        });

        if ($changed) {
            $this->fireOrder($newStatus === Order::STATUS_PAID ? 'restaurant.order.paid' : 'restaurant.order.status', $order);
        }

        return $changed;
    }

    /** Where a dish or order is in the kitchen: pending 0, preparing 1, ready 2, served 3. -1 = removed or unknown. */
    public static function itemRank(?string $status): int
    {
        $rank = array_search($status ?? 'pending', self::KITCHEN_FLOW, true);

        return $rank === false ? -1 : $rank;
    }

    /** The whole order moved on: every dish behind it comes along (removed ones stay removed). */
    private function raiseItems(Order $order, string $status): void
    {
        $rank = self::itemRank($status);
        if ($rank < 1) {
            return;
        }
        $order->items()
            ->where(fn ($q) => $q->whereNull('status')->orWhereIn('status', array_slice(self::KITCHEN_FLOW, 0, $rank)))
            ->update(['status' => $status]);
    }

    /** A combo's step from its dishes: preparing once one is started, ready once all are. */
    public static function comboStep(Collection $parts): string
    {
        // An outsourced part (a canned drink) says nothing about the kitchen
        $parts = $parts->reject(fn (OrderItem $i) => $i->no_kitchen);
        if ($parts->isEmpty()) {
            return 'served';
        }
        $ranks = $parts->map(fn (OrderItem $i) => max(0, self::itemRank($i->status)));

        return self::KITCHEN_FLOW[max((int) $ranks->min(), $ranks->max() > 0 ? 1 : 0)];
    }

    /**
     * The dishes the kitchen makes: removed ones and combo lines left out (the
     * combo's own dishes are lines of their own).
     *
     * @param  Collection<int, OrderItem>  $items
     * @return Collection<int, OrderItem>
     */
    public static function kitchenLines(Collection $items): Collection
    {
        $parents = $items->pluck('combo_parent_id')->filter()->map(fn ($id) => (int) $id)->flip();

        return $items->reject(fn (OrderItem $i) => $parents->has((int) $i->id) || self::itemRank($i->status) < 0)->values();
    }

    /**
     * A station moved its dishes on: the order follows. Preparing once any
     * dish is started, ready once all are ready, served once all went out.
     * Only forward. Call it inside a transaction holding the order's lock.
     */
    public function followItems(Order $order): void
    {
        $all   = $order->items()->get();
        $items = self::kitchenLines($all);
        if ($items->isEmpty()) {
            return;
        }
        // A combo line shows how far its dishes got
        foreach ($all->whereNotNull('combo_parent_id')->groupBy('combo_parent_id') as $parentId => $parts) {
            $step   = self::comboStep($parts);
            $parent = $all->firstWhere('id', (int) $parentId);
            if ($parent && $parent->status !== $step) {
                $parent->update(['status' => $step]);
            }
        }
        $lowest  = $items->min(fn (OrderItem $i) => self::itemRank($i->status));
        // Packaged products and outsourced dishes that skip the kitchen start out served: they say nothing about the kitchen
        $started = $items->contains(fn (OrderItem $i) => ! $i->product_id && ! $i->no_kitchen && self::itemRank($i->status) > 0);
        $target  = max($lowest, $started ? 1 : 0);

        if ($target <= self::itemRank($order->status)) {
            return;
        }
        $order->update(['status' => self::KITCHEN_FLOW[$target]]);
        if ($target === 3) {
            $this->ingredients->deductForOrder($order);
        }
    }

    /**
     * Cancel an unpaid order: packaged stock goes back and the table is freed.
     *
     * $foodMade: the kitchen already cooked it, so its ingredients are recorded
     * as waste instead of staying in (or going back to) stock. Null = nobody was
     * asked (web kitchen screen, older apps): ready and served food was made.
     */
    public function cancel(Order $order, ?bool $foodMade = null): void
    {
        DB::transaction(function () use ($order, $foodMade) {
            $this->lockFresh($order);
            $this->cancelLocked($order, $foodMade);
        });

        $this->fireOrder('restaurant.order.cancelled', $order);
    }

    private function cancelLocked(Order $order, ?bool $foodMade): void
    {
        if ($order->status === Order::STATUS_PAID) {
            throw ValidationException::withMessages(['order' => 'A paid order cannot be cancelled.']);
        }
        if ($order->status === Order::STATUS_CANCELLED) {
            return;
        }
        $this->assertNothingPaid($order, 'cancel it');

        $this->markCancelled($order, $foodMade);
    }

    /**
     * Kitchen screen "clear": a finished order moves on to served (it still has to
     * be paid), anything unfinished is cancelled. Nothing is deleted.
     */
    public function clearFromKitchen(Order $order): void
    {
        if (in_array($order->status, [Order::STATUS_SERVED, ...self::CLOSED_STATUSES], true)) {
            return;
        }

        $items     = self::kitchenLines($order->items()->get()); // fresh: the kitchen changes item statuses
        $allServed = $items->isNotEmpty()
            && $items->every(fn (OrderItem $i) => $i->status === 'served');

        if (! $allServed) {
            $this->cancel($order);

            return;
        }

        DB::transaction(function () use ($order) {
            $this->lockFresh($order);
            if (in_array($order->status, [Order::STATUS_SERVED, ...self::CLOSED_STATUSES], true)) {
                return;
            }

            $order->update(['status' => Order::STATUS_SERVED]);
            $this->ingredients->deductForOrder($order);
        });
    }

    /**
     * Take payment for an order: creates the POS sale, settles it and frees the table.
     * $paidAt: when it was really paid, for a payment taken offline and uploaded later.
     */
    public function complete(
        Order $order,
        Business $business,
        User $user,
        string $paymentMethod,
        ?float $amountTendered = null,
        ?int $creditAccountId = null,
        ?\DateTimeInterface $paidAt = null,
    ): Sale {
        return DB::transaction(function () use ($order, $business, $user, $paymentMethod, $amountTendered, $creditAccountId, $paidAt) {
            // Lock the order so two tills can't take payment for it at once.
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            $this->assertCanPay($order, $paymentMethod);

            $order->load('items');
            $lines = [];
            foreach ($order->items->whereNull('combo_parent_id') as $item) {
                $lines[] = [$item->displayName(), $item->quantity, (float) $item->unit_price, $item->lineTotal(), $item];
            }
            // Charges are part of the total, so each gets its own line and the sale adds up.
            // They cost nothing to make: cost 0, not unknown.
            $discount = round((float) $order->discount_amount, 2);
            if ($discount > 0) {
                $lines[] = [$this->discountLabel($order), 1, -$discount, -$discount, 0.0];
            }
            foreach ($this->chargeLines($order) as [$label, $amount]) {
                $lines[] = [$label, 1, $amount, $amount, 0.0];
            }

            $sale = $this->recordSale(
                $business, $user, $paymentMethod, $amountTendered, $creditAccountId,
                round((float) $order->total, 2), 'Restaurant Order #' . $order->order_number, $lines, $paidAt,
            );
            $this->markPaid($order, $sale->id, $paymentMethod);
            // An unserved order's food cost is frozen in markPaid, so fill the costs in after it
            $this->fillFoodCosts($sale, $lines);

            return $sale;
        });
    }

    /** The whole order can be paid this way now. Lock the order first. */
    public function assertCanPay(Order $order, string $paymentMethod): void
    {
        if ($order->status === Order::STATUS_PAID || $order->sale_id) {
            throw ValidationException::withMessages(['order' => "Order {$order->order_number} is already paid."]);
        }
        if ($order->status === Order::STATUS_CANCELLED) {
            throw ValidationException::withMessages(['order' => "Order {$order->order_number} was cancelled."]);
        }
        $this->assertMethodFits($order, $paymentMethod);
        if ($order->payments()->exists()) {
            throw ValidationException::withMessages(['order' => "Part of order {$order->order_number} is already paid. Pay the rest as a split."]);
        }
    }

    /**
     * Close an order that a hotel guest pays at check-out: no sale and no money now.
     * Call inside a transaction, after assertCanPay.
     *
     * @return ?float what the food cost, or null when no cost is known
     */
    public function closeToRoom(Order $order): ?float
    {
        $this->markPaid($order, null, Order::PAID_TO_ROOM);
        $costs = $order->items()->whereNull('combo_parent_id')->with(['menuItem.ingredients', 'comboItems'])->get()
            ->map(fn (OrderItem $i) => ($unit = $this->unitCost($i)) === null ? null : $unit * (int) $i->quantity)
            ->filter(fn (?float $c) => $c !== null);

        return $costs->isEmpty() ? null : round($costs->sum(), 2);
    }

    /**
     * The order was charged to the wrong room: it is unpaid again. Its ingredients stay out of
     * stock, so it is a served order. It goes back to its table only when no new guests are there.
     */
    public function reopenFromRoom(Order $order, \DateTimeInterface $closedAt): void
    {
        $tables = app(TableStatusService::class);
        $table  = $order->table_id && $tables->canTakeBack((int) $order->table_id, $closedAt) ? (int) $order->table_id : null;
        $order->update(['status' => Order::STATUS_SERVED, 'payment_method' => null, 'table_id' => $table]);
        $this->raiseItems($order, Order::STATUS_SERVED);
        if ($table) {
            $tables->occupy($table);
        }
        $this->fireOrder('restaurant.order.status', $order);
    }

    /**
     * Create and settle the POS sale for a payment. Call inside a transaction.
     *
     * The optional 5th value of a line is its cost: a number per unit, null when
     * unknown, or the OrderItem it came from (its cost is set by fillFoodCosts).
     *
     * @param  list<array{0: string, 1: int|float, 2: float, 3: float, 4?: OrderItem|float|null}>  $lines  [name, qty, unit price, line total, cost]
     */
    public function recordSale(
        Business $business,
        User $user,
        string $paymentMethod,
        ?float $amountTendered,
        ?int $creditAccountId,
        float $total,
        string $notes,
        array $lines,
        ?\DateTimeInterface $soldAt = null,
    ): Sale {
        $soldAt ??= now();
        $total    = round($total, 2);
        // Not cash in the drawer: a transfer, or money the delivery app pays out later
        $method   = in_array($paymentMethod, ['transfer', 'app'], true) ? Sale::PAYMENT_CARD : $paymentMethod;
        $tendered = $amountTendered ?? $total;

        $sale = $business->sales()->create([
            'user_id'           => $user->id,
            'sale_number'       => app(SaleService::class)->nextSaleNumber($business),
            'status'            => Sale::STATUS_COMPLETED,
            'payment_method'    => $method,
            'channel'           => Sale::CHANNEL_RETAIL,
            'credit_account_id' => $creditAccountId,
            'subtotal'          => $total,
            'total'             => $total,
            'amount_paid'       => $total,
            'amount_tendered'   => $tendered,
            'change_amount'     => max(0, round($tendered - $total, 2)),
            'notes'             => $notes,
            'sold_at'           => $soldAt,
            'is_settled'        => true,
            'settled_at'        => $soldAt,
        ]);

        foreach (array_values($lines) as $sort => $line) {
            [$name, $qty, $unit, $lineTotal] = $line;
            $cost = $line[4] ?? null;
            SaleItem::create([
                'pos_sale_id'     => $sale->id,
                'product_name'    => mb_substr((string) $name, 0, 255),
                'quantity'        => $qty,
                'unit_cost'       => is_float($cost) || is_int($cost) ? round((float) $cost, 2) : null,
                'unit_sell_price' => round($unit, 2),
                'line_total'      => round($lineTotal, 2),
                'sort_order'      => $sort,
            ]);
        }

        app(SalePaymentSettlementService::class)->settle($sale, $business, $user, $creditAccountId, $total, $method);

        return $sale;
    }

    /**
     * Copy each dish's cost onto its sale line, so the sale shows the real profit.
     * Call after markPaid: that is when an unserved order's food cost is frozen.
     *
     * @param  list<array{0: string, 1: int|float, 2: float, 3: float, 4?: OrderItem|float|null}>  $lines  the lines given to recordSale
     */
    public function fillFoodCosts(Sale $sale, array $lines): void
    {
        foreach (array_values($lines) as $sort => $line) {
            $item = $line[4] ?? null;
            if (! $item instanceof OrderItem) {
                continue;
            }
            $fresh = $item->fresh(['menuItem.ingredients', 'comboItems']);
            $cost  = $fresh ? $this->unitCost($fresh) : null;
            if ($cost !== null) {
                SaleItem::where('pos_sale_id', $sale->id)->where('sort_order', $sort)->update(['unit_cost' => round($cost, 2)]);
            }
        }
    }

    /** What one unit of this line cost to make or buy, or null when it is not known. */
    private function unitCost(OrderItem $item): ?float
    {
        $qty = max(1, (int) $item->quantity);

        // Frozen when the order was served or paid (a combo's includes its dishes)
        if ($item->food_cost !== null) {
            return (float) $item->food_cost / $qty;
        }

        // An Inventory product: what the stock batches it took cost
        if ($item->product_id) {
            $cost = $covered = 0.0;
            foreach ($item->stock_allocations ?? [] as $a) {
                if (! isset($a['unit_cost'])) {
                    return null;
                }
                $covered += (float) ($a['quantity'] ?? 0);
                $cost    += (float) ($a['quantity'] ?? 0) * (float) $a['unit_cost'];
            }

            return $cost > 0 && $covered >= $qty ? $cost / $covered : null;
        }

        // Not frozen yet (a split part paid before the order was served): today's recipe cost
        if ($item->menuItem && $item->comboItems->isEmpty()) {
            $plate = $item->menuItem->ingredients->sum(
                fn ($i) => (float) $i->pivot->quantity_required * (float) $i->cost_per_unit
            ) + (float) OutsourceStockService::lineCost($item) / $qty;

            return $plate > 0 ? (float) $plate : null;
        }

        return null;
    }

    /**
     * The bill is settled: use up the ingredients if not yet served, close the order, free the table.
     * $paymentMethod stays null for a split bill, where each part keeps its own.
     * $saleId is null for an order that goes on a hotel bill.
     */
    public function markPaid(Order $order, ?int $saleId, ?string $paymentMethod = null): void
    {
        // Ingredients come off when the order is served; an order paid
        // straight from an earlier status still has to use them up.
        if ($order->status !== Order::STATUS_SERVED) {
            $this->ingredients->deductForOrder($order);
        }

        $order->update(['sale_id' => $saleId, 'payment_method' => $paymentMethod, 'status' => Order::STATUS_PAID]);
        $this->releaseTable($order->table_id, true);
        $this->fireOrder('restaurant.order.paid', $order);
    }

    /** Once a part of the bill is paid, nothing may lower what the order owes. */
    private function assertNothingPaid(Order $order, string $what, bool $wholeBill = false): void
    {
        // A split part can close one order of a takeaway bill and leave the next one untouched.
        $orderIds = $wholeBill
            ? Order::where('business_id', $order->business_id)->onBill((int) ($order->bill_order_id ?? $order->id))->pluck('id')
            : [$order->id];

        if (OrderPayment::whereIn('order_id', $orderIds)->exists()) {
            throw ValidationException::withMessages([
                'order' => "Part of order {$order->order_number} is already paid, so you can't {$what}.",
            ]);
        }
    }

    public function linkSale(Order $order, int $saleId): void
    {
        $order->update(['sale_id' => $saleId, 'status' => Order::STATUS_PAID]);
        $this->releaseTable($order->table_id, true);
    }

    /** Mark the table free, unless another unpaid order or (when not paid) seated guests still hold it. */
    public function releaseTable(?int $tableId, bool $paid = false): void
    {
        if ($tableId) {
            app(TableStatusService::class)->release($tableId, $paid);
        }
    }

    /** Lock the order's row and reload it, so a change made on another screen is seen. */
    private function lockFresh(Order $order): void
    {
        Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
        $order->refresh();
    }

    private function markCancelled(Order $order, ?bool $foodMade = null): void
    {
        $wasServed  = $order->status === Order::STATUS_SERVED; // its ingredients are already out of stock
        $asked      = $foodMade !== null;
        $foodMade ??= in_array($order->status, [Order::STATUS_READY, Order::STATUS_SERVED], true);

        foreach ($order->items()->get() as $item) {
            $this->restoreItemStock($item);
            // Nobody was asked: a dish the kitchen never made goes back on the shelf
            $this->outsourced->giveBack($order, $item, (int) $item->quantity, $foodMade && ($asked || ! $item->no_kitchen), 'cancelled');
        }

        if ($wasServed) {
            $this->ingredients->restoreForOrder($order, $foodMade);
        } elseif ($foodMade) {
            $this->ingredients->wasteForOrder($order);
        }

        $order->update(['status' => Order::STATUS_CANCELLED]);
        $this->moveDeliveryFee($order);
        $this->releaseTable($order->table_id);
    }

    /** The fee is on the first order of a delivery: when that one is cancelled, the next open one carries it. */
    private function moveDeliveryFee(Order $order): void
    {
        if ($order->order_type !== 'delivery' || (float) $order->delivery_fee <= 0) {
            return;
        }

        $next = Order::where('business_id', $order->business_id)
            ->onBill((int) ($order->bill_order_id ?? $order->id))
            ->whereNotIn('status', self::CLOSED_STATUSES)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();
        if ($next && (float) $next->delivery_fee <= 0) {
            $next->update(['delivery_fee' => $order->delivery_fee]);
            $this->recalculate($next);
        }
    }

    private function createItem(Order $order, array $line): OrderItem
    {
        $productId   = $line['product_id'] ?? null;
        $qty         = max(1, (int) ($line['quantity'] ?? 1));
        $allocations = null;

        if ($productId) {
            $product = Product::where('business_id', $order->business_id)->find($productId);
            if ($product) {
                $allocations = $this->stockConsumption->consumeFifo($product, (float) $qty);
            } else {
                $productId = null;
            }
        }

        // Options: unit_price is the dish's base price; the server checks the picks
        // against the menu and adds their price. A client that sends no option_ids
        // (the older web screen) skips the check.
        [$options, $delta] = [null, 0.0];
        $basePrice         = (float) $line['unit_price'];

        // Sold from a menu (Lunch, Delivery): that menu sets the price, not the till.
        if (! empty($line['menu_id']) && ! empty($line['menu_item_id'])) {
            $basePrice = app(MenuSetService::class)->priceFor(
                (int) $order->business_id, (int) $line['menu_id'], (int) $line['menu_item_id'],
                (string) $order->order_type, (string) $line['name'],
            );
        }

        // A combo: the picked dishes become lines of their own, at no price
        $menuItem = ! empty($line['menu_item_id'])
            ? MenuItem::where('business_id', $order->business_id)->find((int) $line['menu_item_id'])
            : null;
        $combo = $menuItem?->isCombo()
            ? app(MenuComboService::class)->resolve($menuItem, (array) ($line['combo_picks'] ?? []))
            : null;

        // Uber Eats, PickMe Food... or wholesale: a price of its own beats the menu's
        if ($menuItem) {
            $basePrice = app(DeliveryServiceCatalog::class)->priceFor($menuItem, $order->delivery_service, $order->price_type) ?? $basePrice;
        }

        if ($combo) {
            $options = array_map(fn ($d) => ['group' => $d['group'], 'name' => $d['menu_item']->name, 'price' => $d['price']], $combo['dishes']);
            $delta   = $combo['delta'];
        } elseif (array_key_exists('option_ids', $line) && ! empty($line['menu_item_id'])) {
            $menuItem = MenuItem::where('business_id', $order->business_id)->find((int) $line['menu_item_id']);
            if ($menuItem) {
                $resolved = app(MenuOptionService::class)->resolve($menuItem, (array) ($line['option_ids'] ?? []));
                $options  = $resolved['lines'] ?: null;
                $delta    = $resolved['delta'];
            }
        }

        // Bought ready made: out of its own stock, and maybe not for the kitchen
        $bought = $menuItem ? $this->outsourced->sell($order, $menuItem, $qty) : [];
        $parts  = array_map(fn ($d) => $this->outsourced->sell($order, $d['menu_item'], $qty), $combo['dishes'] ?? []);
        if ($parts !== [] && collect($parts)->every(fn ($p) => ! empty($p['no_kitchen']))) {
            $bought = ['no_kitchen' => true, 'status' => 'served']; // nothing in the combo to cook
        }

        $item = OrderItem::create($bought + [
            'order_id'          => $order->id,
            'menu_item_id'      => $line['menu_item_id'] ?? null,
            'product_id'        => $productId,
            'stock_allocations' => $allocations,
            'name'              => $line['name'],
            'quantity'          => $qty,
            'unit_price'        => max(0, round($basePrice + $delta, 2)),
            'notes'             => $line['notes'] ?? null,
            'options'           => $options,
            'status'            => $productId ? 'served' : 'pending',
        ]);

        foreach ($combo['dishes'] ?? [] as $k => $d) {
            OrderItem::create($parts[$k] + [
                'order_id'        => $order->id,
                'menu_item_id'    => $d['menu_item']->id,
                'combo_parent_id' => $item->id,
                'name'            => $d['menu_item']->name,
                'quantity'        => $qty,
                'unit_price'      => 0,
                'status'          => 'pending',
            ]);
        }

        return $item;
    }

    /** Put back the packaged-product stock a line took, batch by batch where known. */
    /**
     * Put a line's packaged stock back, or only $quantity of it.
     *
     * @return array|null the batches the rest of the line still uses
     */
    private function restoreItemStock(OrderItem $item, ?int $quantity = null): ?array
    {
        $allocations = $item->stock_allocations;
        $quantity  ??= (int) $item->quantity;
        $product     = $item->product_id ? Product::find($item->product_id) : null;
        if (! $product) {
            return $allocations;
        }

        // Lines saved before batches were recorded: put the quantity back on the product only.
        if (empty($allocations)) {
            $this->stockConsumption->restoreSaleItem(null, (float) $quantity, $product);

            return $allocations;
        }

        $back = (float) $quantity;
        $kept = [];
        foreach ($allocations as $a) {
            $used = (float) ($a['quantity'] ?? 0);
            // Taking all of it back: whatever was recorded, down to the last fraction
            $take = $quantity >= $item->quantity ? $used : min($back, $used);
            $back = round($back - $take, 3);
            if ($take > 0) {
                $this->stockConsumption->restoreSaleItem(
                    isset($a['product_stock_layer_id']) ? (int) $a['product_stock_layer_id'] : null,
                    $take,
                    $product,
                );
            }
            if ($used - $take > 0.0005) {
                $kept[] = ['quantity' => round($used - $take, 3)] + $a;
            }
        }

        return $kept;
    }

    private function assertOpen(Order $order): void
    {
        if (in_array($order->status, self::CLOSED_STATUSES, true)) {
            throw ValidationException::withMessages(['order' => "Order {$order->order_number} is {$order->status} and can no longer be changed."]);
        }
    }

    /** Switch the service charge off (or back on) for one unpaid order. */
    public function setServiceChargeWaived(Order $order, bool $waived): Order
    {
        $this->assertOpen($order);
        if ($waived !== (bool) $order->service_charge_waived) {
            $this->assertNothingPaid($order, 'change the service charge');
        }

        return DB::transaction(function () use ($order, $waived) {
            $order->update(['service_charge_waived' => $waived]);
            $this->recalculate($order);

            return $order->refresh();
        });
    }

    /**
     * Bill maths, done only here so every screen and the sale agree:
     * service charge on (subtotal - discount), tax on that plus the service
     * charge, then the delivery fee (not taxed) on top.
     */
    private function recalculate(Order $order): void
    {
        $order->refresh();
        $subtotal = round((float) $order->items->sum(fn ($i) => $i->unit_price * $i->quantity), 2);
        // Worked out again as dishes are added or removed; an amount never goes above the dishes
        $discount = match ($order->discount_type) {
            BillDiscountService::PERCENT => round($subtotal * (float) $order->discount_value / 100, 2),
            BillDiscountService::AMOUNT  => min($subtotal, round((float) $order->discount_value, 2)),
            default                      => min($subtotal, (float) $order->discount_amount),
        };
        $base     = max(0, $subtotal - $discount);

        $service = $order->service_charge_waived
            ? 0.0
            : round($base * (float) $order->service_charge_percent / 100, 2);

        $taxBase = $base + $service;
        $lines   = [];
        $tax     = 0.0;
        foreach ($order->tax_lines ?? [] as $line) {
            $amount = ($line['type'] ?? '') === 'flat'
                ? ($base > 0 ? round((float) $line['value'], 2) : 0.0)
                : round($taxBase * (float) $line['value'] / 100, 2);
            $lines[] = [...$line, 'amount' => $amount];
            $tax    += $amount;
        }

        $order->update([
            'subtotal'       => $subtotal,
            'discount_amount' => $discount,
            'service_charge' => $service,
            'tax_lines'      => $lines,
            'tax_amount'     => round($tax, 2),
            'total'          => round($base + $service + $tax + (float) $order->delivery_fee, 2),
        ]);
    }

    /**
     * Non-item lines of the bill: service charge, each tax, delivery fee.
     *
     * @return list<array{0: string, 1: float}>
     */
    public function chargeLines(Order $order): array
    {
        $lines = [];

        $service = round((float) $order->service_charge, 2);
        if ($service > 0) {
            $lines[] = ['Service charge (' . $this->pct($order->service_charge_percent) . ')', $service];
        }

        foreach ($order->tax_lines ?? [] as $t) {
            $amount = round((float) ($t['amount'] ?? 0), 2);
            if ($amount > 0) {
                $label   = ($t['type'] ?? '') === 'flat' ? $t['name'] : $t['name'] . ' (' . $this->pct($t['value']) . ')';
                $lines[] = [$label, $amount];
            }
        }

        $fee = round((float) $order->delivery_fee, 2);
        if ($fee > 0) {
            $lines[] = ['Delivery fee', $fee];
        }

        return $lines;
    }

    private function pct(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') . '%';
    }

    /** Delivery details only belong on delivery orders; other types get them cleared. */
    private function deliveryFields(string $orderType, array $data): array
    {
        if ($orderType !== 'delivery') {
            return ['delivery_address' => null, 'delivery_fee' => 0, 'rider_name' => null];
        }

        $address = trim((string) ($data['delivery_address'] ?? ''));
        $rider   = trim((string) ($data['rider_name'] ?? ''));

        return [
            'delivery_address' => $address !== '' ? $address : null,
            'delivery_fee'     => max(0, round((float) ($data['delivery_fee'] ?? 0), 2)),
            'rider_name'       => $rider !== '' ? $rider : null,
        ];
    }

    /**
     * The hotel room a room service order goes to. The guest must be in it now. Call after the
     * business is locked: a check-out locks it too, so the guest cannot leave in between.
     */
    private function roomFields(Business $business, array $data): array
    {
        if ($data['order_type'] !== Order::ROOM_SERVICE) {
            return [];
        }
        $stay = app(HotelRestaurantService::class)->guestIn($business, (int) ($data['stay_id'] ?? 0));

        return [
            'hotel_stay_id' => $stay->id,
            'room_name'     => $stay->room_name,
            'customer_name' => trim((string) ($data['customer_name'] ?? '')) ?: $stay->guestName(),
        ];
    }

    /** Who delivers it and which prices it is sold at. A till that sends no service is an older one: nothing is changed. */
    private function serviceFields(Business $business, array $data): array
    {
        $fields = [
            'delivery_service' => null, 'delivery_service_name' => null, 'delivery_ref' => null,
            'price_type'       => ($data['price_type'] ?? null) === DeliveryServiceCatalog::WHOLESALE ? DeliveryServiceCatalog::WHOLESALE : null,
        ];
        if ($data['order_type'] !== 'delivery' || empty($data['delivery_service'])) {
            return $fields;
        }

        return [
            ...$fields,
            ...app(DeliveryServiceCatalog::class)->forOrder($business, $data['delivery_service'], $data['delivery_service_name'] ?? null),
            'delivery_ref' => trim((string) ($data['delivery_ref'] ?? '')) ?: null,
        ];
    }

    /** "Paid by Uber Eats" only makes sense on an order that service delivers. */
    public function assertMethodFits(Order $order, string $paymentMethod): void
    {
        if ($paymentMethod === 'app' && ! $order->isAppDelivery()) {
            throw ValidationException::withMessages(['payment_method' => "Order {$order->order_number} was not sent through a delivery app. Choose another payment method."]);
        }
        if ($paymentMethod === Order::PAID_TO_ROOM && $order->order_type === 'delivery') {
            throw ValidationException::withMessages(['order' => 'A delivery order cannot be charged to a room.']);
        }
    }

    private function generateOrderNumber(Business $business): string
    {
        $prefix = 'ORD-' . date('ymd') . '-';
        // Longest first, so ...-1000 sorts above ...-999.
        $last   = Order::where('business_id', $business->id)
            ->where('order_number', 'like', $prefix . '%')
            ->orderByRaw('LENGTH(order_number) DESC')
            ->orderByDesc('order_number')
            ->value('order_number');

        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }

    /** restaurant.order.* webhook / automation events. */
    private function fireOrder(string $event, Order $order): void
    {
        try {
            $order->loadMissing(['items', 'table']);
            $payload = [
                'order' => [
                    'id'             => $order->id,
                    'number'         => $order->order_number,
                    'type'           => $order->order_type,
                    'delivery_service' => $order->delivery_service_name,
                    'delivery_ref'   => $order->delivery_ref,
                    'price_type'     => $order->price_type ?? 'retail',
                    'status'         => $order->status,
                    'table'          => $order->table?->name,
                    'room'           => $order->room_name,
                    'customer_name'  => $order->customer_name,
                    'customer_phone' => $order->customer_phone,
                    'sale_id'        => $order->sale_id,
                    'payment_method' => $order->payment_method,
                    'subtotal'       => (float) $order->subtotal,
                    'discount'       => (float) $order->discount_amount,
                    'service_charge' => (float) $order->service_charge,
                    'total'          => (float) $order->total,
                    'items'          => $order->items->map(fn ($i) => [
                        'menu_item_id' => $i->menu_item_id,
                        'product_id'   => $i->product_id,
                        'name'         => $i->name,
                        'qty'          => (int) $i->quantity,
                        'unit_price'   => (float) $i->unit_price,
                        'status'       => $i->status,
                    ])->values()->all(),
                ],
            ];
        } catch (\Throwable) {
            return;
        }

        BusinessEvent::fireFor($event, (int) $order->business_id, $payload);
    }
}
