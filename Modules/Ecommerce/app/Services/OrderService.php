<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Ecommerce\Models\Listing;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Models\Store;

class OrderService
{
    public function __construct(private readonly PaymentGatewayService $gateways) {}

    public function list(Business $business, array $filters = []): LengthAwarePaginator
    {
        $status = (string) ($filters['status'] ?? '');
        $search = trim((string) ($filters['search'] ?? ''));

        return Order::query()
            ->where('business_id', $business->id)
            ->withCount('items')
            ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(fn ($w) => $w->where('order_no', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%"));
            })
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function update(Order $order, array $data): Order
    {
        $order->fill($data);
        $statusChanged = $order->isDirty('status') || $order->isDirty('payment_status');
        if ($order->isDirty('payment_status')) {
            // Refunded keeps the original paid date; back to unpaid clears it.
            $order->paid_at = match ($order->payment_status) {
                'paid'   => $order->paid_at ?? now(),
                'unpaid' => null,
                default  => $order->paid_at,
            };
        }
        $order->save();

        $fresh = $order->fresh(['items', 'events']);
        if ($statusChanged) {
            $this->fireOrder('ecom.order.updated', $fresh);
        }

        return $fresh;
    }

    /**
     * Place a storefront order. Prices are always re-read from the published
     * listings — the browser only sends listing ids and quantities.
     *
     * A listing of a main product needs a variant_id per line (the option the customer chose);
     * the order line then records that variant, so stock and reports see Blue / M, not the main product.
     *
     * @param array<int, array{listing_id:int, variant_id?:?int, quantity:numeric}> $lines
     */
    public function place(Store $store, array $customer, array $lines, string $paymentMethod): Order
    {
        $qtyByLine = []; // "listingId:variantId" => qty
        foreach ($lines as $line) {
            $id  = (int) ($line['listing_id'] ?? 0);
            $vid = (int) ($line['variant_id'] ?? 0);
            $qty = (float) ($line['quantity'] ?? 0);
            if ($id > 0 && $qty > 0) {
                $key = $id . ':' . $vid;
                $qtyByLine[$key] = ($qtyByLine[$key] ?? 0) + $qty;
            }
        }
        if (! $qtyByLine) {
            throw ValidationException::withMessages(['items' => 'Your cart is empty.']);
        }
        $listingIds = array_values(array_unique(array_map(fn ($k) => (int) explode(':', $k)[0], array_keys($qtyByLine))));

        $listings = Listing::query()
            ->where('business_id', $store->business_id)
            ->where('is_published', true)
            ->whereIn('id', $listingIds)
            ->whereHas('product', fn ($p) => $p->where('is_active', true))
            ->with(['product.variants'])
            ->get()
            ->keyBy('id');

        if ($listings->count() !== count($listingIds)) {
            throw ValidationException::withMessages(['items' => 'Some items in your cart are no longer available. Please refresh and try again.']);
        }

        if (! in_array($paymentMethod, $this->allowedMethods($store), true)) {
            throw ValidationException::withMessages(['payment_method' => 'That payment method is not available.']);
        }

        $items    = [];
        $subtotal = 0.0;
        foreach ($qtyByLine as $key => $qty) {
            [$lid, $vid] = array_map('intval', explode(':', $key));
            $l = $listings[$lid];

            if ($l->product?->has_variants) {
                $variant = $vid > 0 ? $l->sellableVariants()->firstWhere('id', $vid) : null;
                if (! $variant) {
                    throw ValidationException::withMessages(['items' => $vid > 0
                        ? 'An option you chose for "' . $l->displayTitle() . '" is no longer available. Please refresh and try again.'
                        : 'Choose the options (for example size or colour) for "' . $l->displayTitle() . '".']);
                }
                $price = $l->variantPrice($variant);
                $item  = [
                    'product_id' => $variant->id,
                    'name'       => $l->displayTitle() . ' - ' . ($variant->variant_label ?: $variant->name),
                    'sku'        => $variant->sku,
                ];
            } else {
                $price = $l->price();
                $item  = [
                    'product_id' => $l->product_id,
                    'name'       => $l->displayTitle(),
                    'sku'        => $l->product?->sku,
                ];
            }

            $lineTotal  = round($price * $qty, 2);
            $subtotal  += $lineTotal;
            $items[]    = $item + [
                'unit_price' => $price,
                'quantity'   => $qty,
                'line_total' => $lineTotal,
            ];
        }
        $subtotal = round($subtotal, 2);

        if ($store->min_order_amount !== null && $subtotal < (float) $store->min_order_amount) {
            throw ValidationException::withMessages(['items' => 'The minimum order amount is ' . number_format((float) $store->min_order_amount, 2) . '.']);
        }

        $shipping = round($store->shippingFor($subtotal, $customer['city'] ?? null), 2);
        $answers  = $this->checkoutAnswers($store, is_array($customer['custom'] ?? null) ? $customer['custom'] : []);

        $order = DB::transaction(function () use ($store, $customer, $items, $subtotal, $shipping, $paymentMethod, $answers) {
            $order = Order::create([
                'business_id'      => $store->business_id,
                'order_no'         => $this->nextOrderNo($store->business_id),
                'access_token'     => Str::random(48),
                'customer_name'    => $customer['name'],
                'customer_email'   => $customer['email'] ?? null,
                'customer_phone'   => $customer['phone'],
                'shipping_address' => $customer['address'],
                'shipping_city'    => $customer['city'] ?? null,
                'notes'            => $customer['notes'] ?? null,
                'custom_fields'    => $answers ?: null,
                'status'           => 'pending',
                'payment_method'   => $paymentMethod,
                'payment_status'   => 'unpaid',
                'subtotal'         => $subtotal,
                'shipping_fee'     => $shipping,
                'total'            => round($subtotal + $shipping, 2),
                'placed_at'        => now(),
            ]);
            $order->items()->createMany($items);

            return $order->load('items');
        });

        $this->fireOrder('ecom.order.placed', $order);

        return $order;
    }

    /**
     * Check the customer's answers to the store's extra checkout fields (sent as
     * key => value) and return them with each field's label as it is now, so the
     * order still reads correctly if the field is renamed or removed later.
     * Unknown keys are ignored; blank optional answers are left out.
     *
     * @return array<int, array{key:string, label:string, value:string}>
     */
    public function checkoutAnswers(Store $store, array $given): array
    {
        $out    = [];
        $errors = [];
        foreach ($store->checkoutFields() as $f) {
            $raw   = $given[$f['key']] ?? null;
            $value = is_scalar($raw) ? trim((string) $raw) : '';
            $err   = "custom.{$f['key']}";

            if ($f['type'] === 'checkbox') {
                $ticked = $value !== '' && filter_var($value, FILTER_VALIDATE_BOOLEAN);
                if ($f['required'] && ! $ticked) {
                    $errors[$err] = "Please tick \"{$f['label']}\".";
                    continue;
                }
                $out[] = ['key' => $f['key'], 'label' => $f['label'], 'value' => $ticked ? 'Yes' : 'No'];
                continue;
            }

            if ($value === '') {
                if ($f['required']) {
                    $errors[$err] = $f['type'] === 'select' ? "Choose {$f['label']}." : "Enter {$f['label']}.";
                }
                continue;
            }

            $max = $f['type'] === 'textarea' ? 2000 : 255;
            if (mb_strlen($value) > $max) {
                $errors[$err] = "{$f['label']} can be at most {$max} characters.";
            } elseif ($f['type'] === 'number' && ! is_numeric($value)) {
                $errors[$err] = "{$f['label']} must be a number.";
            } elseif ($f['type'] === 'date' && ! self::isDate($value)) {
                $errors[$err] = "{$f['label']} must be a valid date.";
            } elseif ($f['type'] === 'select' && ! in_array($value, $f['options'], true)) {
                $errors[$err] = "Choose one of the listed options for {$f['label']}.";
            } else {
                $out[] = ['key' => $f['key'], 'label' => $f['label'], 'value' => $value];
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /** A real calendar date in YYYY-MM-DD form (what <input type="date"> sends). */
    private static function isDate(string $v): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** @return string[] payment methods the storefront currently offers */
    public function allowedMethods(Store $store): array
    {
        return array_merge(
            array_keys(array_filter([
                'cod'           => $store->cod_enabled,
                'bank_transfer' => $store->bank_transfer_enabled,
            ])),
            // Hide gateways that cannot take the store's currency (e.g. PayPal with LKR).
            array_values(array_filter(
                $this->gateways->usableKeys($store->business_id),
                fn ($k) => $this->gateways->currencyProblem($k, strtoupper((string) $store->currency)) === null,
            )),
        );
    }

    private function nextOrderNo(int $businessId): string
    {
        // Lock this business's order rows so two concurrent checkouts can't draw the same number.
        $seq = Order::where('business_id', $businessId)->lockForUpdate()->count() + 1;

        do {
            $no = 'WEB-' . str_pad((string) $seq++, 6, '0', STR_PAD_LEFT);
        } while (Order::where('business_id', $businessId)->where('order_no', $no)->exists());

        return $no;
    }

    public function format(Order $o, bool $withItems = false): array
    {
        $data = [
            'id'               => $o->id,
            'order_no'         => $o->order_no,
            'customer_name'    => $o->customer_name,
            'customer_email'   => $o->customer_email,
            'customer_phone'   => $o->customer_phone,
            'shipping_address' => $o->shipping_address,
            'shipping_city'    => $o->shipping_city,
            'notes'            => $o->notes,
            'custom_fields'    => array_values(is_array($o->custom_fields) ? $o->custom_fields : []),
            'status'           => $o->status,
            'payment_method'   => $o->payment_method,
            'payment_status'   => $o->payment_status,
            'payment_reference' => $o->payment_reference,
            'paid_at'          => $o->paid_at?->toIso8601String(),
            'subtotal'         => (float) $o->subtotal,
            'shipping_fee'     => (float) $o->shipping_fee,
            'total'            => (float) $o->total,
            'tracking_no'      => $o->tracking_no,
            'internal_note'    => $o->internal_note,
            'items_count'      => $o->items_count ?? $o->items?->count(),
            'placed_at'        => $o->placed_at?->toIso8601String(),
        ];

        if ($withItems) {
            $data['items'] = $o->items->map(fn ($i) => [
                'id'         => $i->id,
                'product_id' => $i->product_id,
                'name'       => $i->name,
                'sku'        => $i->sku,
                'unit_price' => (float) $i->unit_price,
                'quantity'   => (float) $i->quantity,
                'line_total' => (float) $i->line_total,
            ])->values();
            $data['events'] = $this->timeline($o);
        }

        return $data;
    }

    /**
     * Order history, oldest first. Orders placed before the history table existed get their
     * "placed" (and "paid") entries rebuilt from placed_at / paid_at.
     *
     * @return array<int, array{type:string, from:?string, to:?string, by:?string, at:?string}>
     */
    public function timeline(Order $o): array
    {
        $events = $o->relationLoaded('events') ? $o->events : collect();

        $out = $events->map(fn ($e) => [
            'type' => $e->type,
            'from' => $e->from_value,
            'to'   => $e->to_value,
            'by'   => $e->by_name,
            'at'   => $e->created_at?->toIso8601String(),
        ])->values()->all();

        if (! $events->contains('type', 'placed') && $o->placed_at) {
            array_unshift($out, ['type' => 'placed', 'from' => null, 'to' => 'pending', 'by' => $o->customer_name, 'at' => $o->placed_at->toIso8601String()]);
        }
        if ($o->paid_at && ! $events->contains(fn ($e) => $e->type === 'payment' && $e->to_value === 'paid')) {
            $out[] = ['type' => 'payment', 'from' => 'unpaid', 'to' => 'paid', 'by' => null, 'at' => $o->paid_at->toIso8601String()];
            usort($out, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));
        }

        return $out;
    }

    /** ecom.order.* webhook / automation events. */
    private function fireOrder(string $event, Order $order): void
    {
        try {
            $payload = ['order' => $this->format($order->loadMissing('items'), true)];
        } catch (\Throwable) {
            return;
        }

        \Modules\Developers\Support\BusinessEvent::fireFor($event, (int) $order->business_id, $payload);
    }
}
