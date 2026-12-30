<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Business\Models\Business;

class HotelRoom extends Model
{
    public const TYPES = ['single', 'double', 'twin', 'family', 'suite'];

    public const STATUSES = ['available', 'occupied', 'cleaning', 'maintenance'];

    protected $table = 'hotel_rooms';

    protected $fillable = ['business_id', 'name', 'type', 'floor', 'max_guests', 'price_per_night', 'status', 'notes'];

    protected $casts = [
        'max_guests'      => 'integer',
        'price_per_night' => 'decimal:2',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
