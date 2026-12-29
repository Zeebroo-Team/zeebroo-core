<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ingredient stock with an expiry date, one row per delivery. Used first to expire first. */
class IngredientBatch extends Model
{
    protected $table = 'restaurant_ingredient_batches';

    protected $fillable = [
        'business_id', 'ingredient_id', 'grn_item_id', 'quantity_received', 'quantity_remaining',
        'quantity_expired', 'received_on', 'expires_on',
    ];

    protected $casts = [
        'quantity_received'  => 'float',
        'quantity_remaining' => 'float',
        'quantity_expired'   => 'float',
        'received_on'        => 'date:Y-m-d',
        'expires_on'         => 'date:Y-m-d',
    ];

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function grnItem(): BelongsTo
    {
        return $this->belongsTo(IngredientGrnItem::class, 'grn_item_id');
    }
}
