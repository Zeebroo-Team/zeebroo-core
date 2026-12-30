<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Business\Models\Business;

class HotelRoom extends Model
{
    public const CONDITIONS = ['clean', 'dirty', 'out_of_order'];

    protected $table = 'hotel_rooms';

    protected $fillable = ['business_id', 'room_type_id', 'name', 'floor', 'is_occupied', 'condition', 'notes'];

    protected $casts = [
        'room_type_id' => 'integer',
        'is_occupied'  => 'boolean',
    ];

    protected $attributes = ['is_occupied' => false, 'condition' => 'clean'];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(HotelRoomType::class, 'room_type_id');
    }
}
