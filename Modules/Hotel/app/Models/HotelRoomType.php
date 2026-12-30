<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HotelRoomType extends Model
{
    protected $table = 'hotel_room_types';

    protected $fillable = ['business_id', 'name', 'max_guests', 'price_per_night', 'description'];

    protected $casts = [
        'max_guests'      => 'integer',
        'price_per_night' => 'decimal:2',
    ];

    public function rooms(): HasMany
    {
        return $this->hasMany(HotelRoom::class, 'room_type_id');
    }
}
