<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One item a guest asked for: waiting, given (only what must come back), done, lost or cancelled. */
class HotelGuestRequest extends Model
{
    protected $table = 'hotel_guest_requests';

    protected $fillable = [
        'business_id', 'booking_id', 'stay_id', 'room_name', 'name', 'kind', 'price', 'quantity', 'note', 'status',
        'charged', 'asked_by', 'given_at', 'given_by', 'closed_at', 'closed_by',
        'from_guest', 'accepted_at', 'accepted_by',
    ];

    protected $casts = [
        'booking_id' => 'integer',
        'stay_id'    => 'integer',
        'price'      => 'decimal:2',
        'quantity'   => 'integer',
        'charged'    => 'decimal:2',
        'given_at'   => 'datetime',
        'closed_at'  => 'datetime',
        'from_guest' => 'boolean', // sent from the guest page
        'accepted_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(HotelBooking::class, 'booking_id');
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(HotelStay::class, 'stay_id');
    }

    /** Sent by a guest, and nobody has looked at it yet. */
    public function isNew(): bool
    {
        return $this->from_guest && $this->status === 'waiting' && $this->accepted_at === null;
    }

    public function scopeFromRoomAndNew(Builder $query): void
    {
        $query->where('from_guest', true)->where('status', 'waiting')->whereNull('accepted_at');
    }

    /** The room now, while the request is open; afterwards the room it was done for. */
    public function roomName(): string
    {
        return in_array($this->status, ['waiting', 'given'], true) ? ($this->stay?->room_name ?? $this->room_name) : $this->room_name;
    }
}
