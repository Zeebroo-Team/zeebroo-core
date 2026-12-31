<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item a guest asked for: waiting, given (only what must come back), done, lost or cancelled. */
class HotelGuestRequest extends Model
{
    protected $table = 'hotel_guest_requests';

    protected $fillable = [
        'business_id', 'booking_id', 'stay_id', 'room_name', 'name', 'kind', 'price', 'quantity', 'note', 'status',
        'charged', 'asked_by', 'given_at', 'given_by', 'closed_at', 'closed_by',
    ];

    protected $casts = [
        'booking_id' => 'integer',
        'stay_id'    => 'integer',
        'price'      => 'decimal:2',
        'quantity'   => 'integer',
        'charged'    => 'decimal:2',
        'given_at'   => 'datetime',
        'closed_at'  => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(HotelBooking::class, 'booking_id');
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(HotelStay::class, 'stay_id');
    }

    /** The room now, while the request is open; afterwards the room it was done for. */
    public function roomName(): string
    {
        return in_array($this->status, ['waiting', 'given'], true) ? ($this->stay?->room_name ?? $this->room_name) : $this->room_name;
    }
}
