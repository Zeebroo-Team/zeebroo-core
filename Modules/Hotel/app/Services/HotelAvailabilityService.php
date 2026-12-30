<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomType;
use Modules\Hotel\Models\HotelSeason;

/** How many rooms of each type are free, and what a night costs. Dates are Y-m-d strings. */
class HotelAvailabilityService
{
    /** @return list<string> every night from $from up to, not including, $to */
    public function nights(string $from, string $to): array
    {
        $nights = [];
        for ($d = CarbonImmutable::parse($from); $d->format('Y-m-d') < $to; $d = $d->addDay()) {
            $nights[] = $d->format('Y-m-d');
        }

        return $nights;
    }

    /**
     * Every room type with its free rooms and price per night.
     * A room that is out of order is left out tonight only: it may be repaired by the next stay.
     *
     * @return list<array{type: HotelRoomType, rooms: int, nights: array<string, array{free: int, booked: int, price: float}>}>
     */
    public function forDates(int $businessId, string $from, string $to, string $today, ?int $exceptBooking = null): array
    {
        $types = HotelRoomType::where('business_id', $businessId)->orderBy('price_per_night')->orderBy('name')->get();
        $rooms = HotelRoom::where('business_id', $businessId)->get(['room_type_id', 'condition'])->groupBy('room_type_id');
        $seasons = HotelSeason::with('prices')->where('business_id', $businessId)
            ->whereDate('start_date', '<', $to)->whereDate('end_date', '>=', $from)->get();
        $booked = $this->booked($businessId, $from, $to, $exceptBooking);
        $nights = $this->nights($from, $to);

        return $types->map(function (HotelRoomType $type) use ($rooms, $seasons, $booked, $nights, $today): array {
            $own = $rooms->get($type->id, collect());
            $broken = $own->where('condition', 'out_of_order')->count();
            $perNight = [];
            foreach ($nights as $night) {
                $taken = $booked[$type->id][$night] ?? 0;
                $season = $seasons->first(fn (HotelSeason $s) => $s->start_date->format('Y-m-d') <= $night && $s->end_date->format('Y-m-d') >= $night);
                $special = $season?->prices->firstWhere('room_type_id', $type->id);
                $perNight[$night] = [
                    'free'   => $own->count() - ($night === $today ? $broken : 0) - $taken,
                    'booked' => $taken,
                    'price'  => (float) ($special ?? $type)->price_per_night,
                ];
            }

            return ['type' => $type, 'rooms' => $own->count(), 'nights' => $perNight];
        })->all();
    }

    /**
     * Refuse to take a room away from its type (deleted or moved to another type) when
     * bookings need it. Call inside a transaction.
     */
    public function ensureRoomIsSpare(HotelRoom $room, string $today): void
    {
        if (! $room->room_type_id) {
            return;
        }
        Business::whereKey($room->business_id)->lockForUpdate()->first(); // a booking may be saved right now

        $booked = $this->booked($room->business_id, $today, '9999-12-31')[$room->room_type_id] ?? [];
        $left = HotelRoom::where('business_id', $room->business_id)->where('room_type_id', $room->room_type_id)->count() - 1;
        $short = array_filter($booked, fn (int $n) => $n > $left);
        if ($short) {
            ksort($short);
            throw ValidationException::withMessages(['room_type_id' => sprintf(
                'Bookings need this room: %s of its type are booked for %s. Change or cancel a booking first.',
                reset($short) === 1 ? '1 room' : reset($short).' rooms',
                CarbonImmutable::parse(array_key_first($short))->format('j M Y'),
            )]);
        }
    }

    /** @return array<int, array<string, int>> booked rooms as [room type id => [night => rooms]] */
    private function booked(int $businessId, string $from, string $to, ?int $exceptBooking = null): array
    {
        $booked = [];
        $bookings = HotelBooking::with('lines')->where('business_id', $businessId)->where('status', 'confirmed')
            ->staysBetween($from, $to)
            ->when($exceptBooking, fn ($q) => $q->whereKeyNot($exceptBooking))
            ->get();
        foreach ($bookings as $b) {
            $nights = $this->nights(max($from, $b->check_in->format('Y-m-d')), min($to, $b->check_out->format('Y-m-d')));
            foreach ($b->lines as $line) {
                foreach ($nights as $night) {
                    $booked[$line->room_type_id][$night] = ($booked[$line->room_type_id][$night] ?? 0) + $line->rooms;
                }
            }
        }

        return $booked;
    }
}
