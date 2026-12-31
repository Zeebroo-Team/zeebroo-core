<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HotelSeason extends Model
{
    protected $table = 'hotel_seasons';

    protected $fillable = ['business_id', 'name', 'start_date', 'end_date'];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date'   => 'date:Y-m-d',
    ];

    public function prices(): HasMany
    {
        return $this->hasMany(HotelSeasonPrice::class, 'season_id');
    }
}
