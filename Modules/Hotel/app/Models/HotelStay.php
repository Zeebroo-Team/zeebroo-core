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
            $stay->guest_code ??= self::makeCode($stay->usedCodes());
        });
    }

    /** @param list<string> $not codes that may not be used again */
    public static function makeCode(array $not = []): string
    {
        do {
            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (in_array($code, $not, true));

        return $code;
    }

    /**
     * Codes this stay may not get: of the last guests of its room, and of the last 1000 stays in the whole hotel.
     * The hotel is needed because a guest who moves takes the code along, and the old room does not remember it.
     *
     * @return list<string>
     */
    public function usedCodes(): array
    {
        $room = self::where('room_id', $this->room_id)->whereNotNull('guest_code')->latest('id')->limit(10)->pluck('guest_code');
        $hotel = self::whereIn('booking_id', HotelBooking::select('id')->where('business_id', $this->booking?->business_id))
            ->whereNotNull('guest_code')->latest('id')->limit(1000)->pluck('guest_code');

        return $room->concat($hotel)->unique()->values()->all();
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
