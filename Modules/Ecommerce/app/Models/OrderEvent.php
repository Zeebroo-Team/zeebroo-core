<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ecom_order_events';

    protected $fillable = ['order_id', 'type', 'from_value', 'to_value', 'user_id', 'by_name', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
