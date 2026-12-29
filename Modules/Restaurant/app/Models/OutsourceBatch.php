<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;

/** Ready-made food received on one GRN line, sold batch by batch (first to expire first). */
class OutsourceBatch extends Model
{
    protected $table = 'restaurant_outsource_batches';

    protected $fillable = [
        'business_id', 'menu_item_id', 'grn_item_id', 'quantity_received', 'quantity_remaining',
        'quantity_expired', 'unit_cost', 'received_on', 'expires_on',
    ];

    protected $casts = [
        'quantity_received'  => 'float',
        'quantity_remaining' => 'float',
        'quantity_expired'   => 'float',
        'unit_cost'          => 'float',
        'received_on'        => 'date:Y-m-d',
        'expires_on'         => 'date:Y-m-d',
    ];
}
