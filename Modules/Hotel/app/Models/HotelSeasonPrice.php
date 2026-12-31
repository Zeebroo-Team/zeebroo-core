<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

class HotelSeasonPrice extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_season_prices';

    protected $fillable = ['season_id', 'room_type_id', 'price_per_night'];

    protected $casts = [
        'room_type_id'    => 'integer',
        'price_per_night' => 'decimal:2',
    ];
}
