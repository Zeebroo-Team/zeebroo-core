<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelPackage;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomType;
use Modules\Hotel\Models\HotelStay;

/**
 * New prices for a guest who is in the hotel: more or fewer guests, a room of
 * another type, or one more room.
 * Only the nights from today on change; nights that have passed keep their price.
 * Nothing is saved here except in apply().
 */
class HotelStayChangeService
{
    public function __construct(
        private readonly HotelAvailabilityService $availability,
        private readonly HotelSourceService $sources,
    ) {}

    /**
     * The booking with another number of guests. Added guests pay the charge of the room type, unless
     * it is free for them, and a package per person at its price of today.
     *
     * @param array<int, int> $guests number of guests per booking line id; a line that is left out stays
     * @return array{booking: HotelBooking, lines: list<array<string, mixed>>, nights: int, extra: float, limits: list<array<string, mixed>>}
     */
    public function guests(HotelBooking $booking, array $guests, bool $charge, string $today): array
    {
        $nights = $this->nightsLeft($booking, $today);
        $types = $this->types($booking);
        $lineOf = $this->linePerStay($booking);
        $lines = $this->ownLines($booking);
        $booked = $this->bookedNights($booking);
        $limits = [];
        $more = 0;    // guests added, less those who left
        $extra = 0.0; // what the added guests cost per night when they are charged

        foreach ($lines as &$line) {
            $type = $types->get($line['room_type_id']);
            $places = $booking->stays->filter(fn (HotelStay $s) => $lineOf[$s->id] === $line['id'])
                ->sum(fn (HotelStay $s) => ($types->get($s->room_type_id) ?? $type)?->max_guests ?? 0);
            $max = max($places, $line['guests']);
            $was = $line['guests'];
            $now = $guests[$line['id']] ?? $was;
            $limits[] = ['id' => $line['id'], 'type_name' => $line['type_name'], 'rooms' => $line['rooms'], 'guests' => $was, 'max' => $max];
            if ($now === $was) {
                continue;
            }
            if ($now < $line['rooms'] || $now > $max) {
                $this->fail('guests', sprintf('%s: enter from %d to %d guests.', $line['type_name'], $line['rooms'], $max));
            }

            $before = $type?->extraGuests($line['rooms'], $was) ?? 0;
            $after = $type?->extraGuests($line['rooms'], $now) ?? 0;
            $perNight = $line['extra_per_night'];
            if ($now > $was) {
                $added = round(($after - $before) * (float) $type?->extra_guest_price, 2);
                $extra += $added;
                $perNight += $charge ? $added : 0;
            } else {
                $perNight = $before > 0 ? round($perNight * $after / $before, 2) : ($after > 0 ? $perNight : 0.0);
            }
            $change = ($perNight - $line['extra_per_night']) * $nights;
            $line = ['guests' => $now, 'extra_per_night' => $perNight] + $this->plus($line, $change, $change, $nights, $booked);
            $more += $now - $was;
        }
        unset($line);

        return $this->priced($booking, $lines, $this->packageChange($booking, 0, $more), $nights) + ['nights' => $nights, 'extra' => round($extra, 2), 'limits' => $limits];
    }

    /**
     * The booking when the guest pays the price of the new room from today on. The room goes to
     * the line of its new type, so added nights later cost the new price too.
     *
     * @return array{booking: HotelBooking, lines: list<array<string, mixed>>, nights: int}
     */
    public function room(HotelBooking $booking, HotelStay $stay, HotelRoom $room, string $today): array
    {
        $nights = $this->nightsLeft($booking, $today);
        $lines = $this->ownLines($booking);
        $at = array_search($this->linePerStay($booking)[$stay->id], array_column($lines, 'id'), true);
        $from = $lines[$at];
        $to = $room->roomType ?? $this->fail('rooms', "Room {$room->name} has no room type, so it has no price. Set its type in Rooms & Rates first.");
        if ($to->id === $from['room_type_id']) {
            return $this->priced($booking, $lines, 0, $nights) + ['nights' => $nights];
        }

        $all = $nights ? $this->availability->byType($booking->business_id, $today, $booking->check_out->format('Y-m-d'), $today, $booking->id, $booking->company) : [];
        $sum = fn (?int $type, string $key): ?float => isset($all[$type]) ? array_sum(array_column($all[$type]['nights'], $key)) : ($nights ? null : 0.0);
        $booked = $this->bookedNights($booking);
        $was = HotelRoomType::find($from['room_type_id']);
        $count = $from['rooms'];
        $guests = $count === 1 ? $from['guests'] : max(1, intdiv($from['guests'], $count));

        // The guests who stay in the other rooms of the line keep their part of the extra charge
        $extras = $was?->extraGuests($count, $from['guests']) ?? 0;
        $kept = $count === 1 || ! $extras ? 0.0
            : round($from['extra_per_night'] * $was->extraGuests($count - 1, $from['guests'] - $guests) / $extras, 2);
        $free = $was && ! $was->chargesExtra($count, $from['guests'], $from['extra_per_night']);
        $new = $free ? 0.0 : round($to->extraGuests(1, $guests) * (float) $to->extra_guest_price, 2);

        $part = fn (?float $v): ?float => $v === null ? null : ($count === 1 ? $v : round($v / $count, 2));
        $extraChange = ($new - ($from['extra_per_night'] - $kept)) * $nights;
        $moved = ['total' => $part($from['total']), 'normal_total' => $part($from['normal_total']),
            'rest_per_night' => $from['rest_per_night'] === null ? null : $from['rest_per_night'] / $count];
        // A type that was deleted has no price any more: use what the room cost per night on average
        $perNight = fn (?float $v) => (float) $v / max(1, $booked) * $nights;
        $target = ['id' => null, 'room_type_id' => $to->id, 'type_name' => $to->name, 'rooms' => 1, 'guests' => $guests, 'extra_per_night' => $new] + $this->plus($moved,
            $sum($to->id, 'price') - ($sum($from['room_type_id'], 'price') ?? $perNight($moved['total'])) + $extraChange,
            $sum($to->id, 'normal') - ($sum($from['room_type_id'], 'normal') ?? $perNight($moved['normal_total'])) + $extraChange, $nights, $booked);

        if ($count === 1) {
            unset($lines[$at]);
            $target['id'] = $from['id'];
        } else {
            $lines[$at] = ['rooms' => $count - 1, 'guests' => $from['guests'] - $guests, 'extra_per_night' => $kept,
                'total' => round($from['total'] - $moved['total'], 2),
                'rest_per_night' => $from['rest_per_night'] === null ? null : $from['rest_per_night'] - $moved['rest_per_night'],
                'normal_total' => $from['normal_total'] === null ? null : round($from['normal_total'] - $moved['normal_total'], 2)] + $from;
        }

        return $this->priced($booking, $this->merge($lines, $target, $booked), 0, $nights) + ['nights' => $nights];
    }

    /**
     * The booking with one more room from today until departure, at the prices of today. More guests than
     * the room price includes pay the charge of the room type, unless it is free for them.
     *
     * @return array{booking: HotelBooking, lines: list<array<string, mixed>>, nights: int, extra: float, max: int}
     */
    public function addRoom(HotelBooking $booking, HotelRoom $room, int $guests, bool $charge, string $today): array
    {
        $nights = $this->nightsLeft($booking, $today);
        if (! $nights) {
            $this->fail('rooms', 'The departure day has come, so no nights are left for another room. Change the departure date first.');
        }
        $type = $room->roomType ?? $this->fail('rooms', "Room {$room->name} has no room type, so it has no price. Set its type in Rooms & Rates first.");
        if ($guests < 1 || $guests > $type->max_guests) {
            $this->fail('guests', "Room {$room->name}: enter from 1 to {$type->max_guests} guests.");
        }
        // This booking counts too: its other rooms are not free
        $types = $this->availability->byType($booking->business_id, $today, $booking->check_out->format('Y-m-d'), $today, null, $booking->company);
        $this->availability->ensureFree([(int) $type->id => 1], $types);

        $sum = fn (string $key): float => array_sum(array_column($types[$type->id]['nights'], $key));
        $extra = round($type->extraGuests(1, $guests) * (float) $type->extra_guest_price, 2);
        $perNight = $charge ? $extra : 0.0;
        $total = round($sum('price') + $perNight * $nights, 2);
        $line = ['id' => null, 'room_type_id' => $type->id, 'type_name' => $type->name, 'rooms' => 1, 'guests' => $guests, 'extra_per_night' => $perNight,
            'total' => $total, 'normal_total' => round($sum('normal') + $perNight * $nights, 2), 'rest_per_night' => $total / $nights];

        return $this->priced($booking, $this->merge($this->ownLines($booking), $line, $this->bookedNights($booking)), $this->packageChange($booking, 1, $guests), $nights)
            + ['nights' => $nights, 'extra' => $extra, 'max' => $type->max_guests];
    }

    /** Save what guests() or room() worked out. @param array{booking: HotelBooking, lines: list<array<string, mixed>>} $new */
    public function apply(HotelBooking $booking, array $new, string $text, ?string $by): void
    {
        $was = (float) $booking->total;
        $booking->update(Arr::only($new['booking']->getAttributes(), ['package_total', 'own_package_total', 'package_rest_per_night', 'source_price', 'total']));
        $booking->lines()->whereNotIn('id', array_filter(array_column($new['lines'], 'id')))->delete();
        foreach ($new['lines'] as $line) {
            $line['id'] ? $booking->lines()->whereKey($line['id'])->update(Arr::except($line, 'id')) : $booking->lines()->create(Arr::except($line, 'id'));
        }
        $money = fn (float $v) => number_format($v, 2);
        $now = (float) $booking->total;
        $booking->billEvents()->create(['text' => mb_substr($text, 0, 120).($now === $was ? ', same price' : ", stay price {$money($was)} to {$money($now)}"), 'user_name' => $by]);
    }

    /** The room type whose price is paid for a room, before it is changed. */
    public function priceTypeId(HotelBooking $booking, HotelStay $stay): ?int
    {
        return $booking->lines->firstWhere('id', $this->linePerStay($booking)[$stay->id])?->room_type_id;
    }

    /**
     * The booking line that each room is paid with. A room that was changed at the same price still
     * belongs to the line of the first room.
     *
     * @return array<int, ?int> line id per stay id
     */
    private function linePerStay(HotelBooking $booking): array
    {
        $open = $booking->lines->pluck('rooms', 'id')->all();
        $found = $booking->stays->mapWithKeys(fn (HotelStay $s) => [$s->id => null])->all();
        $rules = [
            fn (HotelStay $s, HotelBookingLine $l) => $s->price_type_id !== null && $l->room_type_id === $s->price_type_id,
            fn (HotelStay $s, HotelBookingLine $l) => $s->room_type_id !== null && $l->room_type_id === $s->room_type_id,
            fn () => true,
        ];
        foreach ($rules as $fits) {
            foreach ($booking->stays as $stay) {
                $line = $found[$stay->id] === null ? $booking->lines->first(fn (HotelBookingLine $l) => $open[$l->id] > 0 && $fits($stay, $l)) : null;
                if ($line) {
                    $found[$stay->id] = (int) $line->id;
                    $open[$line->id]--;
                }
            }
        }

        return $found;
    }

    /** @return list<array<string, mixed>> the lines at the hotel's own price, with their id */
    private function ownLines(HotelBooking $booking): array
    {
        return array_map(fn (array $line, int $id) => ['id' => $id] + $line, $this->sources->ownLines($booking), $booking->lines->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /** @return Collection<int, HotelRoomType> */
    private function types(HotelBooking $booking): Collection
    {
        return HotelRoomType::whereIn('id', $booking->lines->pluck('room_type_id')->merge($booking->stays->pluck('room_type_id'))->filter()->unique())->get()->keyBy('id');
    }

    /**
     * A booking has one line per room type.
     *
     * @param array<int, array<string, mixed>> $lines
     * @param array<string, mixed> $new
     * @return list<array<string, mixed>>
     */
    private function merge(array $lines, array $new, int $booked): array
    {
        $lines = array_values($lines);
        $at = array_search($new['room_type_id'], array_column($lines, 'room_type_id'), true);
        if ($at === false) {
            return [...$lines, $new];
        }
        $rest = $this->restOf($lines[$at], $booked) + $this->restOf($new, $booked);
        foreach (['rooms', 'guests', 'extra_per_night', 'total'] as $key) {
            $lines[$at][$key] += $new[$key];
        }
        $lines[$at]['normal_total'] = $lines[$at]['normal_total'] === null || $new['normal_total'] === null ? null : $lines[$at]['normal_total'] + $new['normal_total'];
        $lines[$at]['rest_per_night'] = $rest;

        return $lines;
    }

    /** What one of the nights left costs now. @param array<string, mixed> $line */
    private function restOf(array $line, int $booked): float
    {
        return $line['rest_per_night'] ?? $line['total'] / max(1, $booked);
    }

    /** What the package costs more per night, at its price of today. */
    private function packageChange(HotelBooking $booking, int $rooms, int $guests): float
    {
        $package = ($rooms || $guests) && $booking->package_id ? HotelPackage::find($booking->package_id) : null;

        return (float) $package?->price * ($package?->charge_per === 'person' ? $guests : $rooms);
    }

    private function bookedNights(HotelBooking $booking): int
    {
        return count($this->availability->nights($booking->check_in->format('Y-m-d'), $booking->check_out->format('Y-m-d')));
    }

    private function nightsLeft(HotelBooking $booking, string $today): int
    {
        return count($this->availability->nights(max($today, $booking->check_in->format('Y-m-d')), $booking->check_out->format('Y-m-d')));
    }

    /** @param array<string, mixed> $line @return array<string, mixed> */
    private function plus(array $line, float $total, float $normal, int $nights, int $booked): array
    {
        return ['rest_per_night' => $nights ? max(0.0, $this->restOf($line, $booked) + $total / $nights) : $line['rest_per_night'],
            'total' => max(0.0, round($line['total'] + $total, 2)),
            'normal_total' => $line['normal_total'] === null ? null : max(0.0, round($line['normal_total'] + $normal, 2))] + $line;
    }

    /**
     * The hotel sells changes to a website booking itself, so they cost its own price with service
     * charge and tax. The price never goes below what the guest paid to the website.
     *
     * @param list<array<string, mixed>> $lines at the hotel's own price
     * @param float $packageChange per night, for the nights left
     * @return array{booking: HotelBooking, lines: list<array<string, mixed>>} a copy of the booking, so asking for a price changes nothing
     */
    private function priced(HotelBooking $booking, array $lines, float $packageChange, int $nights): array
    {
        $copy = $booking->replicate();
        $package = $this->sources->ownPackage($booking);
        if ($packageChange && $nights) {
            $rest = (float) ($booking->package_rest_per_night ?? $package / $this->bookedNights($booking));
            $copy->package_rest_per_night = max(0.0, $rest + $packageChange);
            $package = max(0.0, round($package + $packageChange * $nights, 2));
        }
        if ($booking->fromWebsite()) {
            $own = $this->ownLines($booking);
            $more = round(array_sum(array_column($lines, 'total')) + $package - array_sum(array_column($own, 'total')) - $this->sources->ownPackage($booking), 2);
            $addOns = array_sum(array_column($booking->addOns(abs($more)), 'amount'));
            $copy->source_price = round(max((float) $booking->source_paid, (float) $booking->source_price + $more + ($more < 0 ? -$addOns : $addOns)), 2);
        }

        return ['lines' => $this->sources->price($copy, $lines, $package), 'booking' => $copy];
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
