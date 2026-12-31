<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HotelRoomType extends Model
{
    protected $table = 'hotel_room_types';

    protected $fillable = ['business_id', 'name', 'max_guests', 'price_per_night', 'description', 'included_guests', 'extra_guest_price'];

    protected $casts = [
        'max_guests'      => 'integer',
        'price_per_night' => 'decimal:2',
        'included_guests' => 'integer',
        'extra_guest_price' => 'decimal:2',
    ];

    /** Guests that the room price does not include. None when the hotel does not charge for them. The desktop does the same: extraGuests() in hotel-bookings.js. */
    public function extraGuests(int $rooms, int $guests): int
    {
        return (float) $this->extra_guest_price > 0 ? max(0, $guests - $rooms * ($this->included_guests ?? $this->max_guests)) : 0;
    }

    /** False when the extra guests of a booking line are free, though the hotel charges for them. */
    public function chargesExtra(int $rooms, int $guests, float $perNight): bool
    {
        return $perNight > 0 || $this->extraGuests($rooms, $guests) === 0;
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(HotelRoom::class, 'room_type_id');
    }
}
