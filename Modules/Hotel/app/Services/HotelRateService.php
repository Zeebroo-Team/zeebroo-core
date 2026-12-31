<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelRoomType;
use Modules\Hotel\Models\HotelSeason;

class HotelRateService
{
    /**
     * Save a season with its price per room type. A night has one price only, so
     * seasons of the same hotel cannot overlap.
     *
     * @param array{name: string, start_date: string, end_date: string, prices: array<int, array{room_type_id: int, price_per_night: float|string}>} $data
     */
    public function saveSeason(Business $business, array $data, ?HotelSeason $season = null): HotelSeason
    {
        return DB::transaction(function () use ($business, $data, $season): HotelSeason {
            Business::whereKey($business->id)->lockForUpdate()->first(); // two PCs saving at once

            $clash = HotelSeason::where('business_id', $business->id)
                ->when($season, fn ($q) => $q->whereKeyNot($season->id))
                ->whereDate('start_date', '<=', $data['end_date'])
                ->whereDate('end_date', '>=', $data['start_date'])
                ->first();
            if ($clash) {
                throw ValidationException::withMessages(['start_date' => sprintf(
                    'These dates overlap with %s (%s to %s).',
                    $clash->name, $clash->start_date->format('j M Y'), $clash->end_date->format('j M Y'),
                )]);
            }

            $season ??= new HotelSeason(['business_id' => $business->id]);
            $season->fill(['name' => $data['name'], 'start_date' => $data['start_date'], 'end_date' => $data['end_date']])->save();
            $season->prices()->delete();
            $season->prices()->createMany($data['prices']);

            return $season->load('prices');
        });
    }

    public function deleteType(HotelRoomType $type): void
    {
        DB::transaction(function () use ($type): void {
            HotelRoomType::whereKey($type->id)->lockForUpdate()->first();
            $rooms = $type->rooms()->count();
            if ($rooms) {
                throw ValidationException::withMessages(['room_type' => $rooms === 1
                    ? '1 room uses this type. Move it to another type first.'
                    : "$rooms rooms use this type. Move them to another type first."]);
            }
            $type->delete();
        });
    }
}
