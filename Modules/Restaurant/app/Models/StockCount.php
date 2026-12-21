<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One time somebody counted the real stock. */
class StockCount extends Model
{
    protected $table = 'restaurant_stock_counts';

    protected $fillable = ['business_id', 'client_ref', 'notes', 'user_name'];

    public function items(): HasMany
    {
        return $this->hasMany(StockCountItem::class);
    }
}
