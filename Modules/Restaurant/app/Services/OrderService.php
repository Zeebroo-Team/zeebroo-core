<?php

namespace Modules\Restaurant\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\SaleItem;
use Modules\Pos\Services\SalePaymentSettlementService;
use Modules\Pos\Services\SaleService;
use Modules\Pos\Services\SaleStockConsumptionService;
use Modules\Product\Models\Product;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Models\RestaurantTable;

class OrderService
{
    /** Statuses where the bill is settled and the order no longer holds a table. */
    public const CLOSED_STATUSES = [Order::STATUS_PAID, Order::STATUS_CANCELLED];

    public function __construct(
        private readonly SaleStockConsumptionService $stockConsumption,
        private readonly IngredientStockService $ingredients,
        private readonly RestaurantSettingsService $settings,
    ) {}

    public function listForBusiness(Business $business, string $status = 'all', string $type = 'all'): LengthAwarePaginator
    {
        $query = Order::where('business_id', $business->id)->with(['table', 'items']);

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
        return DB::transaction(function () use ($business, $data) {
            // Lock the business row so two tills can't take the same order number.
            Business::whereKey($business->id)->lockForUpdate()->first();

            $order = Order::create([
                'business_id'     => $business->id,
                'table_id'        => $data['table_id'] ?? null,
                'order_number'    => $this->generateOrderNumber($business),
                'order_type'      => $data['order_type'],
                'customer_name'   => $data['customer_name'] ?? null,
                'customer_phone'  => $data['customer_phone'] ?? null,
                ...$this->deliveryFields($data['order_type'], $data),
                ...$this->settings->snapshotFor($business, $data['order_type']),
                'service_charge_waived' => (bool) ($data['service_charge_waived'] ?? false),
                'notes'           => $data['notes'] ?? null,
                'status'          => Order::STATUS_PENDING,
                'subtotal'        => 0,
                'discount_amount' => 0,
                'total'           => 0,
            ]);

            foreach ($data['items'] ?? [] as $line) {
                if (empty($line['name']) || (float) ($line['unit_price'] ?? 0) <= 0) {
                    continue;
                }
                $this->createItem($order, $line);
            }

            $this->recalculate($order);

            if ($order->table_id) {
                RestaurantTable::where('id', $order->table_id)->update(['status' => 'occupied']);
            }

            return $order;
        });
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
            if (array_key_exists('customer_name', $data))  $fields['customer_name']  = $data['customer_name'];
            if (array_key_exists('customer_phone', $data)) $fields['customer_phone'] = $data['customer_phone'];

            $order->update($fields);
            $this->recalculate($order);

            return $order->refresh();
        });
    }

    /** Take one line off an open order and put back any packaged stock it used. */
    public function removeItem(Order $order, OrderItem $item): void
    {
        $this->assertOpen($order);

        DB::transaction(function () use ($order, $item) {
            $this->restoreItemStock($item);
            $item->delete();

            if ($order->items()->count() === 0) {
                // Nothing left: cancel rather than delete, so the order stays on record.
                $this->markCancelled($order);

                return;
            }

            $this->recalculate($order);
        });
    }

    public function transitionStatus(Order $order, string $newStatus): bool
    {
        if (! $order->canTransitionTo($newStatus)) {
            return false;
        }

        if ($newStatus === Order::STATUS_CANCELLED) {
            $this->cancel($order);

            return true;
        }

        DB::transaction(function () use ($order, $newStatus) {
            $order->update(['status' => $newStatus]);

            if ($newStatus === Order::STATUS_SERVED) {
                $this->ingredients->deductForOrder($order);
            }

            if (in_array($newStatus, self::CLOSED_STATUSES, true)) {
                $this->releaseTable($order->table_id);
            }
        });

        return true;
    }

    /** Cancel an unpaid order: packaged stock and used ingredients go back, the table is freed. */
    public function cancel(Order $order): void
    {
        if ($order->status === Order::STATUS_PAID) {
            throw ValidationException::withMessages(['order' => 'A paid order cannot be cancelled.']);
        }
        if ($order->status === Order::STATUS_CANCELLED) {
            return;
        }

        DB::transaction(fn () => $this->markCancelled($order));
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

        $items     = $order->items()->get(); // fresh: the kitchen changes item statuses
        $allServed = $items->isNotEmpty()
            && $items->every(fn (OrderItem $i) => $i->status === 'served');

        if (! $allServed) {
            $this->cancel($order);

            return;
        }

        DB::transaction(function () use ($order) {
            $order->update(['status' => Order::STATUS_SERVED]);
            $this->ingredients->deductForOrder($order);
        });
    }

    /** Take payment for an order: creates the POS sale, settles it and frees the table. */
    public function complete(
        Order $order,
        Business $business,
        User $user,
        string $paymentMethod,
        ?float $amountTendered = null,
        ?int $creditAccountId = null,
    ): Sale {
        return DB::transaction(function () use ($order, $business, $user, $paymentMethod, $amountTendered, $creditAccountId) {
            // Lock the order so two tills can't take payment for it at once.
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status === Order::STATUS_PAID || $order->sale_id) {
                throw ValidationException::withMessages(['order' => "Order {$order->order_number} is already paid."]);
            }
            if ($order->status === Order::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['order' => "Order {$order->order_number} was cancelled."]);
            }

            $order->load('items');
            $total    = round((float) $order->total, 2);
            $method   = $paymentMethod === 'transfer' ? Sale::PAYMENT_CARD : $paymentMethod;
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
                'notes'             => 'Restaurant Order #' . $order->order_number,
                'sold_at'           => now(),
                'is_settled'        => true,
                'settled_at'        => now(),
            ]);

            $sort = 0;
            foreach ($order->items as $item) {
                SaleItem::create([
                    'pos_sale_id'     => $sale->id,
                    'product_name'    => mb_substr($item->displayName(), 0, 255),
                    'quantity'        => $item->quantity,
                    'unit_sell_price' => $item->unit_price,
                    'line_total'      => $item->lineTotal(),
                    'sort_order'      => $sort++,
                ]);
            }

            // Charges are part of the total, so each gets its own line and the sale adds up.
            foreach ($this->chargeLines($order) as [$label, $amount]) {
                SaleItem::create([
                    'pos_sale_id'     => $sale->id,
                    'product_name'    => $label,
                    'quantity'        => 1,
                    'unit_sell_price' => $amount,
                    'line_total'      => $amount,
                    'sort_order'      => $sort++,
                ]);
            }

            // Ingredients come off when the order is served; an order paid
            // straight from an earlier status still has to use them up.
            if ($order->status !== Order::STATUS_SERVED) {
                $this->ingredients->deductForOrder($order);
            }

            $order->update(['sale_id' => $sale->id, 'status' => Order::STATUS_PAID]);
            $this->releaseTable($order->table_id);

            app(SalePaymentSettlementService::class)->settle($sale, $business, $user, $creditAccountId, $total, $method);

            return $sale;
        });
    }

    public function linkSale(Order $order, int $saleId): void
    {
        $order->update(['sale_id' => $saleId, 'status' => Order::STATUS_PAID]);
        $this->releaseTable($order->table_id);
    }

    /** Mark the table free, unless another unpaid order is still sitting on it. */
    public function releaseTable(?int $tableId): void
    {
        if (! $tableId) {
            return;
        }

        $stillOpen = Order::where('table_id', $tableId)
            ->whereNotIn('status', self::CLOSED_STATUSES)
            ->exists();

        if (! $stillOpen) {
            RestaurantTable::where('id', $tableId)->update(['status' => 'available']);
        }
    }

    private function markCancelled(Order $order): void
    {
        $wasServed = $order->status === Order::STATUS_SERVED;

        foreach ($order->items()->get() as $item) {
            $this->restoreItemStock($item);
        }

        if ($wasServed) {
            $this->ingredients->restoreForOrder($order);
        }

        $order->update(['status' => Order::STATUS_CANCELLED]);
        $this->releaseTable($order->table_id);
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
        if (array_key_exists('option_ids', $line) && ! empty($line['menu_item_id'])) {
            $menuItem = MenuItem::where('business_id', $order->business_id)->find((int) $line['menu_item_id']);
            if ($menuItem) {
                $resolved = app(MenuOptionService::class)->resolve($menuItem, (array) ($line['option_ids'] ?? []));
                $options  = $resolved['lines'] ?: null;
                $delta    = $resolved['delta'];
            }
        }

        return OrderItem::create([
            'order_id'          => $order->id,
            'menu_item_id'      => $line['menu_item_id'] ?? null,
            'product_id'        => $productId,
            'stock_allocations' => $allocations,
            'name'              => $line['name'],
            'quantity'          => $qty,
            'unit_price'        => max(0, round((float) $line['unit_price'] + $delta, 2)),
            'notes'             => $line['notes'] ?? null,
            'options'           => $options,
            'status'            => $productId ? 'served' : 'pending',
        ]);
    }

    /** Put back the packaged-product stock a line took, batch by batch where known. */
    private function restoreItemStock(OrderItem $item): void
    {
        if (! $item->product_id) {
            return;
        }

        $product = Product::find($item->product_id);
        if (! $product) {
            return;
        }

        $allocations = $item->stock_allocations;

        // Lines saved before batches were recorded: put the quantity back on the product only.
        if (empty($allocations)) {
            $this->stockConsumption->restoreSaleItem(null, (float) $item->quantity, $product);

            return;
        }

        foreach ($allocations as $a) {
            $this->stockConsumption->restoreSaleItem(
                isset($a['product_stock_layer_id']) ? (int) $a['product_stock_layer_id'] : null,
                (float) ($a['quantity'] ?? 0),
                $product,
            );
        }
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
        $base     = max(0, $subtotal - (float) $order->discount_amount);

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
}
