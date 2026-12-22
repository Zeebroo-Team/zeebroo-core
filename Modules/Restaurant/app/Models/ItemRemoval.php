<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;

/** A dish taken off an order after it was sent to the kitchen. */
class ItemRemoval extends Model
{
    protected $table = 'restaurant_item_removals';

    protected $fillable = [
        'business_id', 'order_id', 'menu_item_id', 'name', 'quantity', 'unit_price',
        'order_status', 'food_made', 'reason', 'removed_by_type', 'removed_by_id', 'removed_by_name',
    ];

    protected $casts = [
        'quantity'   => 'integer',
        'unit_price' => 'decimal:2',
        'food_made'  => 'boolean',
    ];
}
