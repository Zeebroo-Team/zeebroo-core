<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

/** What a company pays for one night in a room type. */
class HotelCompanyPrice extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_company_prices';

    protected $fillable = ['company_id', 'room_type_id', 'price_per_night'];

    protected $casts = ['room_type_id' => 'integer', 'price_per_night' => 'decimal:2'];
}
