<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;

class StockCountItem extends Model
{
    protected $table = 'restaurant_stock_count_items';

    public $timestamps = false;

    protected $fillable = ['stock_count_id', 'ingredient_id', 'name', 'unit', 'expected', 'counted', 'unit_cost'];

    protected $casts = ['expected' => 'float', 'counted' => 'float', 'unit_cost' => 'float'];

    /** Below zero = missing, above = more than the system knew about. */
    public function difference(): float
    {
        return round($this->counted - $this->expected, 3);
    }

    public function value(): float
    {
        return round($this->difference() * $this->unit_cost, 2);
    }
}
