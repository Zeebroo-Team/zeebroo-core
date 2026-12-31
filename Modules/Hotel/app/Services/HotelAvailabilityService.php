<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelCompany;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomType;
use Modules\Hotel\Models\HotelSeason;
use Modules\Hotel\Models\HotelSpecialPrice;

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
     * The price is the special price of the night, else the season's, else the one of the type.
     * A company pays its own price instead of the season's or the one of the type, but gets the special price when that is lower.
     * A room that is out of order is left out tonight only: it may be repaired by the next stay.
     *
     * @return list<array{type: HotelRoomType, rooms: int, nights: array<string, array{free: int, booked: int, price: float, normal: float, company: ?float, special: ?float, season: ?string}>}>
     */
    public function forDates(int $businessId, string $from, string $to, string $today, ?int $exceptBooking = null, ?HotelCompany $company = null): array
    {
        $types = HotelRoomType::where('business_id', $businessId)->orderBy('price_per_night')->orderBy('name')->get();
        $rooms = HotelRoom::where('business_id', $businessId)->get(['room_type_id', 'condition'])->groupBy('room_type_id');
        $seasons = HotelSeason::with('prices')->where('business_id', $businessId)
            ->whereDate('start_date', '<', $to)->whereDate('end_date', '>=', $from)->get();
        $specials = HotelSpecialPrice::where('business_id', $businessId)->where('night', '>=', $from)->where('night', '<', $to)->get()
            ->mapWithKeys(fn (HotelSpecialPrice $p) => [$p->room_type_id.'|'.$p->night->format('Y-m-d') => (float) $p->price]);
        $booked = $this->booked($businessId, $from, $to, $today, $exceptBooking);
        $nights = $this->nights($from, $to);

        return $types->map(function (HotelRoomType $type) use ($rooms, $seasons, $specials, $booked, $nights, $today, $company): array {
            $own = $rooms->get($type->id, collect());
            $broken = $own->where('condition', 'out_of_order')->count();
            $perNight = [];
            foreach ($nights as $night) {
                $taken = $booked[$type->id][$night] ?? 0;
                $season = $seasons->first(fn (HotelSeason $s) => $s->start_date->format('Y-m-d') <= $night && $s->end_date->format('Y-m-d') >= $night);
                $seasonPrice = $season?->prices->firstWhere('room_type_id', $type->id);
                $normal = (float) ($seasonPrice ?? $type)->price_per_night;
                $agreed = $company?->priceOf((int) $type->id, $normal);
                $special = $specials[$type->id.'|'.$night] ?? null;
                $special = $special !== null && $special < ($agreed ?? $normal) ? $special : null; // never dearer than without it
                $perNight[$night] = [
                    'free'    => $own->count() - ($night === $today ? $broken : 0) - $taken,
                    'booked'  => $taken,
                    'price'   => $special ?? $agreed ?? $normal,
                    'normal'  => $normal,
                    'company' => $agreed,
                    'special' => $special,
                    'season'  => $seasonPrice ? $season->name : null, // whose price the normal price is
                ];
            }

            return ['type' => $type, 'rooms' => $own->count(), 'nights' => $perNight];
        })->all();
    }

    /** forDates() as [room type id => ...]. @return array<int, array<string, mixed>> */
    public function byType(int $businessId, string $from, string $to, string $today, ?int $exceptBooking = null, ?HotelCompany $company = null): array
    {
        return collect($this->forDates($businessId, $from, $to, $today, $exceptBooking, $company))->keyBy(fn (array $t) => $t['type']->id)->all();
    }

    /**
     * Refuse when a room type has too few free rooms on any night.
     *
     * @param array<int, int> $wanted rooms per room type id
     * @param array<int, array<string, mixed>> $types from byType()
     * @param (\Closure(string, int, int): bool)|null $skip nights not to check: (night, type id, rooms)
     */
    public function ensureFree(array $wanted, array $types, ?\Closure $skip = null): void
    {
        foreach ($wanted as $typeId => $rooms) {
            if (! isset($types[$typeId])) {
                throw ValidationException::withMessages(['lines' => 'One of the room types was deleted. Go back and choose the rooms again.']);
            }
            foreach ($types[$typeId]['nights'] as $night => $n) {
                if ($rooms <= $n['free'] || ($skip && $skip($night, $typeId, $rooms))) {
                    continue;
                }
                throw ValidationException::withMessages(['lines' => sprintf('%s: %s free on the night of %s.', $types[$typeId]['type']->name,
                    $n['free'] <= 0 ? 'no rooms are' : ($n['free'] === 1 ? 'only 1 room is' : "only {$n['free']} rooms are"),
                    CarbonImmutable::parse($night)->format('j M Y'))]);
            }
        }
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

        if ($room->activeStay()->exists()) {
            throw ValidationException::withMessages(['room_type_id' => 'A guest is in this room. Check the guest out or change the room first.']);
        }
        $booked = $this->booked($room->business_id, $today, '9999-12-31', $today)[$room->room_type_id] ?? [];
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
    private function booked(int $businessId, string $from, string $to, string $today, ?int $exceptBooking = null): array
    {
        $booked = [];
        $bookings = HotelBooking::with('lines', 'stays')->where('business_id', $businessId)->whereIn('status', ['confirmed', 'checked_in'])
            ->staysBetween($from, $to)
            ->when($exceptBooking, fn ($q) => $q->whereKeyNot($exceptBooking))
            ->get();
        foreach ($bookings as $b) {
            $nights = $this->nights(max($from, $b->check_in->format('Y-m-d')), min($to, $b->until($today)));
            // After check-in the rooms themselves count: a guest may have been moved to another type
            if ($b->status === 'checked_in') {
                foreach ($b->stays as $stay) {
                    foreach ($nights as $night) {
                        if ($stay->countsOn($night)) {
                            $booked[$stay->room_type_id][$night] = ($booked[$stay->room_type_id][$night] ?? 0) + 1;
                        }
                    }
                }
                continue;
            }
            foreach ($b->lines->pluck('rooms', 'room_type_id') as $typeId => $count) {
                foreach ($nights as $night) {
                    $booked[$typeId][$night] = ($booked[$typeId][$night] ?? 0) + $count;
                }
            }
        }

        return $booked;
    }
}
