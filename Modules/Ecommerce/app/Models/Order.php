<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const STATUSES         = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'];
    public const OFFLINE_METHODS  = ['cod', 'bank_transfer'];
    public const PAYMENT_STATUSES = ['unpaid', 'paid', 'refunded'];

    /** @return string[] online gateway keys (every PaymentGateway catalog entry) */
    public static function onlineMethods(): array
    {
        return array_keys(PaymentGateway::CATALOG);
    }

    /** @return string[] */
    public static function paymentMethods(): array
    {
        return array_merge(self::OFFLINE_METHODS, self::onlineMethods());
    }

    public function isOnlinePayment(): bool
    {
        return isset(PaymentGateway::CATALOG[$this->payment_method]);
    }

    protected $table = 'ecom_orders';

    // Same as the column defaults, so a fresh model knows them before it is reloaded.
    protected $attributes = ['status' => 'pending', 'payment_status' => 'unpaid'];

    protected $fillable = [
        'business_id',
        'order_no',
        'access_token',
        'customer_name',
        'customer_email',
        'customer_phone',
        'shipping_address',
        'shipping_city',
        'notes',
        'custom_fields',
        'status',
        'payment_method',
        'payment_status',
        'payment_reference',
        'paid_at',
        'subtotal',
        'shipping_fee',
        'total',
        'tracking_no',
        'internal_note',
        'placed_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal'     => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'total'        => 'decimal:2',
            'placed_at'    => 'datetime',
            'paid_at'      => 'datetime',
            'custom_fields' => 'array',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('created_at')->orderBy('id');
    }

    /** Fields whose changes go into the order history, with the event type they log as. */
    private const TRACKED = ['status' => 'status', 'payment_status' => 'payment', 'tracking_no' => 'tracking'];

    protected static function booted(): void
    {
        // Every writer (desktop, storefront checkout, payment gateway callbacks) goes through
        // Eloquent, so the history is recorded here once instead of at each call site.
        static::created(function (Order $o) {
            self::logEvent($o, 'placed', null, $o->status, null, $o->customer_name);
        });

        static::updated(function (Order $o) {
            $user = auth()->user();
            foreach (self::TRACKED as $field => $type) {
                if ($o->wasChanged($field)) {
                    self::logEvent($o, $type, $o->getOriginal($field), $o->{$field}, $user?->id, $user?->name);
                }
            }
        });
    }

    private static function logEvent(Order $o, string $type, ?string $from, ?string $to, ?int $userId, ?string $by): void
    {
        // Orders can be written before the history migration has run (and in tests with a partial schema).
        // Checked on each write (orders change rarely); not cached so a later migration is picked up.
        if (! \Illuminate\Support\Facades\Schema::hasTable('ecom_order_events')) {
            return;
        }

        OrderEvent::create([
            'order_id'   => $o->id,
            'type'       => $type,
            'from_value' => $from,
            'to_value'   => $to,
            'user_id'    => $userId,
            'by_name'    => $by,
            'created_at' => now(),
        ]);
    }
}
