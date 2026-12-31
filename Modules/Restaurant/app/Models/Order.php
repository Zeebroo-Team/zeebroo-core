<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Sale;
use Modules\Restaurant\Services\DeliveryServiceCatalog;

class Order extends Model
{
    protected $table = 'restaurant_orders';

    protected $fillable = [
        'business_id',
        'table_id',
        'bill_order_id',
        'sale_id',
        'payment_method',
        'order_number',
        'order_type',
        'hotel_stay_id',
        'room_name',
        'status',
        'customer_name',
        'customer_phone',
        'delivery_service',
        'delivery_service_name',
        'delivery_ref',
        'price_type',
        'delivery_address',
        'rider_name',
        'notes',
        'subtotal',
        'discount_amount',
        'discount_type',
        'discount_value',
        'discount_reason',
        'discount_by_type',
        'discount_by_id',
        'discount_by_name',
        'discounted_at',
        'service_charge_percent',
        'service_charge_waived',
        'service_charge',
        'tax_lines',
        'tax_amount',
        'delivery_fee',
        'total',
    ];

    protected $casts = [
        'hotel_stay_id'   => 'integer',
        'subtotal'        => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'discount_value'  => 'decimal:2',
        'discounted_at'   => 'datetime',
        'delivery_fee'    => 'decimal:2',
        'service_charge_percent' => 'decimal:2',
        'service_charge_waived'  => 'boolean',
        'service_charge'  => 'decimal:2',
        'tax_lines'       => 'array',
        'tax_amount'      => 'decimal:2',
        'total'           => 'decimal:2',
    ];

    public const STATUS_PENDING   = 'pending';
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_READY     = 'ready';
    public const STATUS_SERVED    = 'served';
    public const STATUS_PAID      = 'paid';
    public const STATUS_CANCELLED = 'cancelled';

    /** Food brought to a hotel guest's room. hotel_stay_id and room_name say which one. */
    public const ROOM_SERVICE = 'room_service';

    /** payment_method of an order that is on a hotel guest's bill: closed, but without a sale. */
    public const PAID_TO_ROOM = 'room';

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'table_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    /** The first order of a bill and the follow-up orders added to it. */
    public function scopeOnBill(Builder $query, int $billId): void
    {
        $query->where(fn (Builder $q) => $q->whereKey($billId)->orWhere('bill_order_id', $billId));
    }

    /** Parts of a split bill paid so far. */
    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class, 'order_id');
    }

    public function paidAmount(): float
    {
        return round((float) $this->payments->sum('amount'), 2);
    }

    /** What is still owed (the whole total until a part is paid). */
    public function balance(): float
    {
        return $this->status === self::STATUS_PAID ? 0.0 : max(0.0, round((float) $this->total - $this->paidAmount(), 2));
    }

    /** @return array<int, int> order_item_id => quantity already paid by item */
    public function paidQuantities(): array
    {
        $out = [];
        foreach ($this->payments as $p) {
            foreach ($p->items ?? [] as $row) {
                $id = (int) ($row['order_item_id'] ?? 0);
                $out[$id] = ($out[$id] ?? 0) + (int) ($row['quantity'] ?? 0);
            }
        }

        return $out;
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'pending'   => '#f59e0b',
            'preparing' => '#3b82f6',
            'ready'     => '#8b5cf6',
            'served'    => '#22c55e',
            'paid'      => '#6b7280',
            'cancelled' => '#ef4444',
            default     => '#9ca3af',
        };
    }

    /** Delivered by Uber Eats, PickMe Food...: not by the restaurant itself. */
    public function isAppDelivery(): bool
    {
        return $this->order_type === 'delivery' && $this->delivery_service && $this->delivery_service !== DeliveryServiceCatalog::OWN;
    }

    public function typeLabel(): string
    {
        return match ($this->order_type) {
            'dine_in'  => 'Dine In',
            'takeaway' => 'Takeaway',
            'delivery' => $this->isAppDelivery() ? 'Delivery - ' . $this->delivery_service_name : 'Delivery',
            self::ROOM_SERVICE => 'Room Service' . ($this->room_name ? ' - ' . self::roomLabel($this->room_name) : ''),
            default    => ucfirst($this->order_type),
        };
    }

    /** "Room 101", also when the hotel named the room "Room 101" itself. */
    public static function roomLabel(string $name): string
    {
        return preg_match('/^room\b/i', $name) ? $name : "Room {$name}";
    }

    public function canTransitionTo(string $status): bool
    {
        $flow = [
            'pending'   => ['preparing', 'cancelled'],
            'preparing' => ['ready', 'cancelled'],
            'ready'     => ['served', 'cancelled'],
            'served'    => ['paid', 'cancelled'],
            'paid'      => [],
            'cancelled' => [],
        ];

        return in_array($status, $flow[$this->status] ?? [], true);
    }
}
