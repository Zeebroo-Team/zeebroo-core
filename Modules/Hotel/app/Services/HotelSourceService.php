<?php

namespace Modules\Hotel\Services;

use Illuminate\Validation\ValidationException;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;

/**
 * Bookings from Booking.com and other websites. The price on the website replaces the hotel's own
 * price of the rooms and package, which is kept so the booking can be made a direct one again.
 * Nothing is saved here except in update().
 */
class HotelSourceService
{
    private const FIELDS = ['source', 'source_name', 'source_ref', 'source_price', 'source_paid'];

    /** @param array{key: string, name?: ?string, ref?: ?string, price?: float|string|null, paid?: float|string|null}|null $source null: booked directly */
    public function set(HotelBooking $booking, ?array $source): void
    {
        $key = $source['key'] ?? 'direct';
        $website = $key !== 'direct';
        $price = $website ? round((float) ($source['price'] ?? 0), 2) : null;
        $paid = $website ? round((float) ($source['paid'] ?? 0), 2) : 0.0;
        if ($website && $price <= 0) {
            $this->fail('source.price', 'Enter the price on the website.');
        }
        if ($website && $paid > $price) {
            $this->fail('source.paid', 'The amount paid on the website cannot be more than the price there.');
        }
        $booking->fill([
            'source'       => $key,
            'source_name'  => $key === 'other' ? $source['name'] ?? null : null,
            'source_ref'   => $website ? $source['ref'] ?? null : null,
            'source_price' => $price,
            'source_paid'  => $paid,
        ]);
    }

    /** A website sells at its own price, so the prices of a company cannot be used as well. */
    public function ensureNoCompany(HotelBooking $booking, bool $company): void
    {
        if ($company && $booking->fromWebsite()) {
            $this->fail('source.key', "This booking is from {$booking->sourceName()}. A booking can have a website or a company, not both.");
        }
    }

    /** True when the source or its money differs from what is saved. */
    public function changed(HotelBooking $booking): bool
    {
        return $booking->exists ? $booking->isDirty(self::FIELDS) : $booking->fromWebsite();
    }

    /** The room lines at the hotel's own price. @return list<array<string, mixed>> */
    public function ownLines(HotelBooking $booking): array
    {
        return $booking->lines->map(fn (HotelBookingLine $l) => [
            'room_type_id' => $l->room_type_id, 'type_name' => $l->type_name, 'rooms' => $l->rooms, 'guests' => $l->guests,
            'total' => (float) ($l->own_total ?? $l->total), 'normal_total' => $l->normal_total === null ? null : (float) $l->normal_total,
            'extra_per_night' => (float) $l->extra_per_night,
            'rest_per_night' => $l->rest_per_night === null ? null : (float) $l->rest_per_night,
        ])->values()->all();
    }

    public function ownPackage(HotelBooking $booking): float
    {
        return (float) ($booking->own_package_total ?? $booking->package_total);
    }

    /**
     * Put the right prices on the booking: the hotel's own, or the website price shared over the
     * rooms and the package.
     *
     * @param list<array<string, mixed>> $lines at the hotel's own price
     * @return list<array<string, mixed>> the same lines with the price to charge
     */
    public function price(HotelBooking $booking, array $lines, float $package): array
    {
        $own = array_map(fn (array $l) => (float) $l['total'], $lines);
        $website = $booking->fromWebsite();
        $parts = [...$own, $package];
        if ($website) {
            // Free at the hotel: share by the number of rooms
            $parts = self::share((float) $booking->source_price, array_sum($parts) > 0 ? $parts : [...array_map(fn (array $l) => (float) $l['rooms'], $lines), 0.0]);
        }
        $booking->fill([
            'package_total'     => array_pop($parts),
            'own_package_total' => $website ? $package : null,
            'total'             => $website ? $booking->source_price : round(array_sum($own) + $package, 2),
        ]);

        return array_map(fn (array $l, float $total) => ['total' => $total, 'own_total' => $website ? (float) $l['total'] : null] + $l, $lines, $parts);
    }

    /** Correct the source of a saved booking, also after check-in. */
    public function update(HotelBooking $booking, ?array $source, ?string $by): void
    {
        $this->set($booking, $source);
        $this->ensureNoCompany($booking, (bool) $booking->company_id);
        if (! $this->changed($booking)) {
            return;
        }
        $lines = $this->price($booking, $this->ownLines($booking), $this->ownPackage($booking));
        $booking->save();
        foreach ($booking->lines->values() as $i => $line) {
            $line->update(['total' => $lines[$i]['total'], 'own_total' => $lines[$i]['own_total']]);
        }
        $this->log($booking, $by);
    }

    public function log(HotelBooking $booking, ?string $by): void
    {
        $money = fn (mixed $v) => number_format((float) $v, 2);
        $booking->billEvents()->create([
            'text'      => 'Booked from: '.($booking->fromWebsite()
                ? "{$booking->sourceName()}, price {$money($booking->source_price)}, paid there {$money($booking->source_paid)}" : 'Direct'),
            'user_name' => $by,
        ]);
    }

    /** Share an amount by weight, in whole cents that add up to it. The desktop does the same: share() in hotel-source.js. @param list<float> $weights @return list<float> */
    public static function share(float $amount, array $weights): array
    {
        $all = array_sum($weights);
        $seen = $given = 0.0;

        return array_map(function (float $w) use ($amount, $all, &$seen, &$given): float {
            $seen += $w;
            $part = round(round($amount * $seen / $all, 2) - $given, 2);
            $given = round($given + $part, 2);

            return $part;
        }, $weights);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
