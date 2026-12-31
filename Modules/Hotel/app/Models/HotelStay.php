<?php

namespace Modules\Hotel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One room of a booking from check-in to check-out. The guest is in the room while left_on is empty. */
class HotelStay extends Model
{
    public $timestamps = false;

    protected $table = 'hotel_stays';

    protected $fillable = ['booking_id', 'room_id', 'room_type_id', 'price_type_id', 'room_name', 'arrived_on', 'left_on', 'added_on', 'guest_code'];

    protected $hidden = ['guest_code'];

    protected $casts = [
        'booking_id'   => 'integer',
        'room_id'      => 'integer',
        'room_type_id' => 'integer',
        'price_type_id' => 'integer', // whose price is paid: another type when the guest was moved at the same price
        'arrived_on'   => 'date:Y-m-d',
        'left_on'      => 'date:Y-m-d',
        'added_on'     => 'date:Y-m-d', // the room was added during the stay; null: from the first night
    ];

    /** Every stay gets its own code for the guest page (HotelGuestPageService). */
    protected static function booted(): void
    {
        static::creating(function (self $stay): void {
            $stay->guest_code ??= self::makeCode();
        });
    }

    public static function makeCode(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** False for the nights before the room was added to the booking. */
    public function countsOn(string $night): bool
    {
        return $this->added_on === null || $this->added_on->format('Y-m-d') <= $night;
    }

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
