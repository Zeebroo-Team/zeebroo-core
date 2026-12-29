<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;

/** One change of an outsourced dish's stock. */
class OutsourceMove extends Model
{
    protected $table = 'restaurant_outsource_moves';

    protected $fillable = [
        'business_id', 'menu_item_id', 'item_name', 'batch_id', 'order_id', 'grn_id', 'type', 'quantity_change',
        'quantity_after', 'unit_cost', 'reason', 'notes', 'user_name', 'client_ref', 'created_at',
    ];

    protected $casts = [
        'quantity_change' => 'float',
        'quantity_after'  => 'float',
        'unit_cost'       => 'float',
    ];
}
