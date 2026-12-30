<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One room of a booking from check-in to check-out. The guest is in the room while left_on is empty. */
class HotelStay extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_stays';

    protected $fillable = ['booking_id', 'room_id', 'room_type_id', 'room_name', 'arrived_on', 'left_on'];

    protected $casts = [
        'booking_id'   => 'integer',
        'room_id'      => 'integer',
        'room_type_id' => 'integer',
        'arrived_on'   => 'date:Y-m-d',
        'left_on'      => 'date:Y-m-d',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(HotelBooking::class, 'booking_id');
    }

    public function guestName(): string
    {
        return (string) ($this->booking->customer?->name ?? $this->booking->guest_name);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(HotelRoom::class, 'room_id');
    }
}
