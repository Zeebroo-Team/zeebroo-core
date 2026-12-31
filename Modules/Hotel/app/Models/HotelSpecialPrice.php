<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

/** The special price of a room type on one night. It counts only while it is below the normal price. */
class HotelSpecialPrice extends Model
{
    protected $table = 'hotel_special_prices';

    protected $fillable = ['business_id', 'room_type_id', 'night', 'price', 'user_name'];

    protected $casts = [
        'room_type_id' => 'integer',
        'night'        => 'date:Y-m-d',
        'price'        => 'decimal:2',
    ];
}
