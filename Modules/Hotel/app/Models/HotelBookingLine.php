<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotelBookingLine extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_booking_lines';

    protected $fillable = ['booking_id', 'room_type_id', 'type_name', 'rooms', 'guests', 'total', 'normal_total', 'own_total', 'extra_per_night', 'rest_per_night'];

    protected $casts = [
        'room_type_id' => 'integer',
        'rooms'        => 'integer',
        'guests'       => 'integer',
        'total'        => 'decimal:2',
        'normal_total' => 'decimal:2',
        'own_total'    => 'decimal:2',
        'extra_per_night' => 'decimal:2',
        'rest_per_night'  => 'decimal:4', // one of the nights left, at the hotel's own price; null: the average
    ];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(HotelRoomType::class, 'room_type_id');
    }

    /** How many guests the extra charge is for. Null when the prices of the room type were changed after the booking. */
    public function extraGuests(): ?int
    {
        $count = $this->roomType?->extraGuests($this->rooms, $this->guests) ?? 0;

        return $count && abs($count * (float) $this->roomType->extra_guest_price - (float) $this->extra_per_night) < 0.01 ? $count : null;
    }
}
