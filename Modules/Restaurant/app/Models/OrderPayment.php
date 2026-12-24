<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One paid part of a split bill, for one order. */
class OrderPayment extends Model
{
    protected $table = 'restaurant_order_payments';

    public const MODE_AMOUNT = 'amount';
    public const MODE_ITEMS  = 'items';

    protected $fillable = ['business_id', 'order_id', 'sale_id', 'payment_method', 'amount', 'mode', 'items'];

    protected $casts = [
        'amount' => 'decimal:2',
        'items'  => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(\Modules\Pos\Models\Sale::class, 'sale_id');
    }
}
