<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Facades\Schema;
use Modules\Pos\Models\Sale;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Models\OrderPayment;

/**
 * The restaurant orders behind a POS sale, for the sale's detail screen.
 * A sale pays one order, a whole bill of several orders, or one part of a
 * split bill (linked through restaurant_order_payments).
 */
class SaleOrderDetailsService
{
    public function __construct(private readonly OrderService $orders) {}

    /** @return list<array<string, mixed>> empty when the sale did not come from the restaurant */
    public function forSale(Sale $sale): array
    {
        if (! Schema::hasTable('restaurant_orders')) {
            return [];
        }

        $partOf = OrderPayment::where('sale_id', $sale->id)->pluck('order_id');

        $orders = Order::where('business_id', $sale->business_id)
            ->where(fn ($q) => $q->where('sale_id', $sale->id)->orWhereIn('id', $partOf))
            ->with(['table', 'items', 'payments.sale:id,sale_number'])
            ->orderBy('id')
            ->get();

        return $orders->map(fn (Order $o) => $this->format($o, $sale))->values()->all();
    }

    private function format(Order $order, Sale $sale): array
    {
        $parts = $order->items->whereNotNull('combo_parent_id')->groupBy('combo_parent_id');

        return [
            'id'               => (int) $order->id,
            'order_number'     => $order->order_number,
            'order_type'       => $order->order_type,
            'type_label'       => $order->typeLabel(),
            'status'           => $order->status,
            'table'            => $order->table?->name,
            'customer_name'    => $order->customer_name,
            'customer_phone'   => $order->customer_phone,
            'delivery_address' => $order->delivery_address,
            'rider_name'       => $order->rider_name,
            'delivery_ref'     => $order->delivery_ref,
            'price_type'       => $order->price_type,
            'notes'            => $order->notes,
            'discount_label'   => (float) $order->discount_amount > 0 ? $this->orders->discountLabel($order) : null,
            'discount_amount'  => round((float) $order->discount_amount, 2),
            'discount_reason'  => $order->discount_reason,
            'discount_by'      => $order->discount_by_name,
            'service_charge_waived' => (bool) $order->service_charge_waived,
            'total'            => round((float) $order->total, 2),
            'ordered_at'       => $order->created_at?->toIso8601String(),
            'items'            => $order->items->whereNull('combo_parent_id')->sortBy('id')
                ->map(fn (OrderItem $i) => [
                    'name'          => $i->name,
                    'quantity'      => (int) $i->quantity,
                    'options_label' => $parts->has($i->id) ? '' : $i->optionsLabel(),
                    'notes'         => $i->notes,
                    'combo_items'   => ($parts->get($i->id) ?? collect())->sortBy('id')
                        ->map(fn (OrderItem $p) => trim($p->name . ($p->optionsLabel() !== '' ? " ({$p->optionsLabel()})" : '')))
                        ->values()->all(),
                    'is_product'    => (bool) $i->product_id,
                ])->values()->all(),
            // Split bill: every part paid on this order, this sale's marked
            'payments'         => $order->payments->sortBy('id')->map(fn (OrderPayment $p) => [
                'sale_id'        => (int) $p->sale_id,
                'sale_number'    => $p->sale?->sale_number,
                'payment_method' => $p->payment_method,
                'amount'         => round((float) $p->amount, 2),
                'mode'           => $p->mode,
                'is_this_sale'   => (int) $p->sale_id === (int) $sale->id,
            ])->values()->all(),
        ];
    }
}
