<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

/** An extra on the price list, such as laundry. */
class HotelChargeItem extends Model
{
    protected $table = 'hotel_charge_items';

    protected $fillable = ['business_id', 'name', 'price'];

    protected $casts = ['price' => 'decimal:2'];
}
