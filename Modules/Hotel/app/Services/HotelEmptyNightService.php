<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelRoomType;
use Modules\Hotel\Models\HotelSpecialPrice;

/**
 * Finds nights with free rooms and suggests a lower price for them. Staff decide: a price
 * changes only when they save one. Dates are Y-m-d strings, "to" is the last night, included.
 */
class HotelEmptyNightService
{
    public const MAX_DAYS = 60;

    private const KEY = 'hotel.empty_nights';

    /** The closer the night, the more of the biggest discount is used: days away => share. */
    private const NEARNESS = [3 => 1.0, 7 => 0.8, 14 => 0.6, 30 => 0.4];

    private const FAR = 0.2;

    public function __construct(private readonly HotelAvailabilityService $availability) {}

    /** @return array{max_percent: float, min_prices: array<int, float>} lowest price per room type id */
    public function settings(Business $business): array
    {
        $saved = $business->getSetting(self::KEY, []);
        $saved = is_array($saved) ? $saved : [];

        return [
            'max_percent' => (float) ($saved['max_percent'] ?? 30),
            'min_prices'  => array_map('floatval', $saved['min_prices'] ?? []),
        ];
    }

    /** @param list<array{room_type_id: int, price: float|string|null}> $minPrices */
    public function saveSettings(Business $business, float $maxPercent, array $minPrices): void
    {
        $min = [];
        foreach ($minPrices as $p) {
            if ((float) $p['price'] > 0) {
                $min[(int) $p['room_type_id']] = round((float) $p['price'], 2);
            }
        }
        $business->setSetting(self::KEY, ['max_percent' => round($maxPercent, 2), 'min_prices' => $min]);
    }

    /**
     * Nights in a row with the same free rooms and prices are one gap. A night with a special
     * price is listed too when it is full, so the price can still be removed.
     *
     * @return list<array<string, mixed>>
     */
    public function gaps(Business $business, string $today, int $days): array
    {
        $settings = $this->settings($business);
        $to = CarbonImmutable::parse($today)->addDays($days)->format('Y-m-d');
        $setBy = HotelSpecialPrice::where('business_id', $business->id)->where('night', '>=', $today)->where('night', '<', $to)->get()
            ->mapWithKeys(fn (HotelSpecialPrice $p) => [$p->room_type_id.'|'.$p->night->format('Y-m-d') => $p->user_name]);

        $gaps = [];
        foreach ($this->availability->forDates($business->id, $today, $to, $today) as $t) {
            $type = $t['type'];
            $open = null; // the gap that the next night may still belong to
            foreach (array_keys($t['nights']) as $away => $night) {
                $n = $t['nights'][$night];
                if ($n['free'] <= 0 && $n['special'] === null) {
                    $open = null;
                    continue;
                }
                $same = [
                    'free'      => max(0, $n['free']),
                    'normal'    => $n['normal'],
                    'special'   => $n['special'],
                    'suggested' => $this->suggest($n['normal'], $n['free'], $t['rooms'], $away, $settings['max_percent'], $settings['min_prices'][$type->id] ?? 0),
                    'set_by'    => $n['special'] === null ? null : $setBy[$type->id.'|'.$night] ?? null,
                ];
                if ($open !== null && array_intersect_key($gaps[$open], $same) === $same) {
                    $gaps[$open]['to'] = $night;
                    $gaps[$open]['nights']++;
                    continue;
                }
                $gaps[] = ['room_type_id' => (int) $type->id, 'name' => $type->name, 'rooms' => $t['rooms'],
                    'from' => $night, 'to' => $night, 'nights' => 1] + $same;
                $open = array_key_last($gaps);
            }
        }

        return $gaps;
    }

    /**
     * Biggest discount x share of rooms that are empty x how close the night is, in steps of 5%.
     * Null when it is too early, the rooms are filling well, or the lowest price is reached.
     */
    public function suggest(float $normal, int $free, int $rooms, int $daysAway, float $maxPercent, float $minPrice): ?float
    {
        if ($free <= 0 || $rooms <= 0) {
            return null;
        }
        $near = self::FAR;
        foreach (self::NEARNESS as $days => $share) {
            if ($daysAway <= $days) {
                $near = $share;
                break;
            }
        }
        // The small addition keeps 15.000000001 and 14.999999999 the same step
        $percent = floor(($maxPercent * min(1, $free / $rooms) * $near + 0.0001) / 5) * 5;
        $price = $normal * (1 - $percent / 100);
        $price = max($price >= 100 ? round($price) : round($price, 2), $minPrice);

        return $percent > 0 && $price < $normal ? $price : null;
    }

    /** Use a special price for these nights. It must be below the normal price of each one. */
    public function setPrice(Business $business, int $typeId, string $from, string $to, float $price, string $today, ?string $by): void
    {
        DB::transaction(function () use ($business, $typeId, $from, $to, $price, $today, $by): void {
            Business::whereKey($business->id)->lockForUpdate()->first(); // a booking may be priced right now
            $end = CarbonImmutable::parse($to)->addDay()->format('Y-m-d');
            $type = $this->availability->byType($business->id, $from, $end, $today)[$typeId]
                ?? $this->fail('room_type_id', 'This room type was deleted. Close this window and try again.');
            $min = $this->settings($business)['min_prices'][$typeId] ?? 0;
            if ($price < $min) {
                $this->fail('price', "The lowest price for {$type['type']->name} is ".number_format($min, 2).'. You can change it in the settings.');
            }
            $normal = min(array_column($type['nights'], 'normal'));
            if ($price >= $normal) {
                $this->fail('price', 'The special price must be lower than the normal price of '.number_format($normal, 2).'.');
            }
            $now = now();
            HotelSpecialPrice::upsert(array_map(fn (string $night) => [
                'business_id' => $business->id, 'room_type_id' => $typeId, 'night' => $night, 'price' => $price,
                'user_name'   => $by, 'created_at' => $now, 'updated_at' => $now,
            ], array_keys($type['nights'])), ['room_type_id', 'night'], ['price', 'user_name', 'updated_at']);
        });
    }

    /** Back to the normal price. Bookings already made keep what they were booked at. */
    public function removePrice(Business $business, int $typeId, string $from, string $to): void
    {
        HotelRoomType::where('business_id', $business->id)->findOrFail($typeId);
        HotelSpecialPrice::where('business_id', $business->id)->where('room_type_id', $typeId)->whereBetween('night', [$from, $to])->delete();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
