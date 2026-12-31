<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelPackage;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelStay;

/** Check-in, check-out, room change and a new departure date. $today is the hotel's own date (Y-m-d). */
class HotelFrontDeskService
{
    public function __construct(
        private readonly HotelAvailabilityService $availability,
        private readonly HotelPaymentService $payments,
        private readonly HotelRestaurantService $restaurant,
        private readonly HotelSourceService $sources,
    ) {}

    /** @param list<int> $roomIds one room for every room that was booked */
    public function checkIn(Business $business, int $bookingId, array $roomIds, string $today): HotelBooking
    {
        return $this->locked($business, $bookingId, 'confirmed', function (HotelBooking $booking) use ($business, $roomIds, $today): void {
            if ($booking->check_in->format('Y-m-d') > $today) {
                $this->fail('status', 'This booking starts on '.$booking->check_in->format('j M Y').'. Change the arrival date first.');
            }
            if ($booking->check_out->format('Y-m-d') <= $today) {
                $this->fail('status', 'The departure date of this booking has passed. Change the dates first.');
            }

            $rooms = HotelRoom::with('activeStay')->where('business_id', $business->id)->whereIn('id', $roomIds)->get();
            if ($rooms->count() !== count($roomIds) || $rooms->count() !== $booking->lines->sum('rooms')) {
                $this->fail('rooms', 'Choose a room for every booked room.');
            }
            foreach ($booking->lines as $line) {
                if ($rooms->where('room_type_id', $line->room_type_id)->count() !== $line->rooms) {
                    $this->fail('rooms', "Choose {$line->rooms} x {$line->type_name}.");
                }
            }
            foreach ($rooms as $room) {
                $this->ensureReady($room);
                $booking->stays()->create(['room_id' => $room->id, 'room_type_id' => $room->room_type_id, 'room_name' => $room->name, 'arrived_on' => $today]);
            }
            $booking->update(['status' => 'checked_in']);
        });
    }

    /** For a check-in made by mistake, on the same day. */
    public function undoCheckIn(Business $business, int $bookingId, string $today): HotelBooking
    {
        return $this->locked($business, $bookingId, 'checked_in', function (HotelBooking $booking) use ($today): void {
            if ($booking->stays->contains(fn (HotelStay $s) => $s->arrived_on->format('Y-m-d') !== $today)) {
                $this->fail('status', 'A check-in can only be undone on the same day. Check the guest out instead.');
            }
            if ($booking->restaurantBills->isNotEmpty()) {
                $this->fail('status', 'A restaurant order is on this bill. Remove it from the bill first.');
            }
            $this->restaurant->ensureNothingOpen($booking);
            $booking->stays()->delete();
            $booking->charges()->update(['room_name' => null]); // the guest may get another room
            $booking->update(['status' => 'confirmed']);
        });
    }

    /** The bill is settled and becomes a sale: see HotelPaymentService::settle(). */
    public function checkOut(Business $business, int $bookingId, array $data, User $user, string $today): HotelBooking
    {
        return $this->locked($business, $bookingId, 'checked_in', function (HotelBooking $booking) use ($business, $data, $user, $today): void {
            $this->restaurant->ensureNothingOpen($booking);
            $this->ensureRequestsSeen($booking, $data['open_requests'] ?? null);
            $this->payments->settle($business, $booking, $user, $data);
            HotelRoom::whereIn('id', $booking->stays->pluck('room_id')->filter())->update(['condition' => 'dirty']);
            $booking->stays()->update(['left_on' => $today]);
            $booking->update(['status' => 'checked_out']);
        });
    }

    /** Move a guest to another room. The price stays as booked, also when the new room is of another type. */
    public function move(Business $business, int $stayId, int $roomId, string $today): HotelBooking
    {
        $stay = HotelStay::whereHas('booking', fn ($q) => $q->where('business_id', $business->id))->findOrFail($stayId);

        return $this->locked($business, $stay->booking_id, 'checked_in', function (HotelBooking $booking) use ($business, $stayId, $roomId, $today): void {
            $stay = $booking->stays->firstWhere('id', $stayId) ?? abort(404);
            $room = HotelRoom::with('activeStay')->where('business_id', $business->id)->findOrFail($roomId);
            $this->ensureReady($room);
            if ($room->room_type_id !== $stay->room_type_id) {
                // The new type loses a room for the rest of the stay, so its bookings must still fit
                $types = $this->availability->byType($business->id, $today, $booking->until($today), $today);
                $this->availability->ensureFree([(int) $room->room_type_id => 1], $types);
            }
            HotelRoom::whereKey($stay->room_id)->update(['condition' => 'dirty']);
            $stay->update(['room_id' => $room->id, 'room_type_id' => $room->room_type_id, 'room_name' => $room->name]);
            $this->restaurant->moveOrders($stay);
        });
    }

    /** What the booking costs with another departure date. Nothing is saved. */
    public function quoteDeparture(Business $business, HotelBooking $booking, string $date, string $today): float
    {
        return $this->departure($business, $booking, $date, $today)['total'];
    }

    public function changeDeparture(Business $business, int $bookingId, string $date, float $total, string $today): HotelBooking
    {
        return $this->locked($business, $bookingId, 'checked_in', function (HotelBooking $booking) use ($business, $date, $total, $today): void {
            $new = $this->departure($business, $booking, $date, $today);
            $this->ensureSameTotal($new['total'], $total);
            foreach ($booking->lines as $line) {
                $line->update(['total' => $new['lines'][$line->id], 'normal_total' => $new['normal'][$line->id], 'own_total' => $new['own'][$line->id]]);
            }
            $booking->update(['check_out' => $date] + Arr::only($new, ['package_total', 'own_package_total', 'source_price', 'total']));
        });
    }

    /**
     * Added nights cost today's prices of the booked room types, or what the company of the booking pays; the nights already agreed keep
     * their price. A shorter stay takes off the average price of the nights that are dropped.
     *
     * The hotel sells added nights of a website booking itself, so they cost the hotel's own price with service charge and tax.
     *
     * @return array{lines: array<int, float>, normal: array<int, ?float>, own: array<int, ?float>, package_total: float, own_package_total: ?float, source_price: ?float, total: float}
     */
    private function departure(Business $business, HotelBooking $booking, string $date, string $today): array
    {
        $in = $booking->check_in->format('Y-m-d');
        $old = $booking->check_out->format('Y-m-d');
        if ($booking->status !== 'checked_in') {
            $this->fail('status', 'This guest is not checked in any more.');
        }
        if ($date === $old || $date < $today || $date <= $in) {
            $this->fail('check_out', $date === $old ? 'Choose another departure date.' : 'The departure cannot be before today or on the arrival day.');
        }
        $nights = count($this->availability->nights($in, $date));
        if ($nights > HotelBooking::MAX_NIGHTS) {
            $this->fail('check_out', 'A stay can be '.HotelBooking::MAX_NIGHTS.' nights at most.');
        }
        $oldNights = count($this->availability->nights($in, $old));
        $packageTotal = $ownPackage = $this->sources->ownPackage($booking);
        $cost = fn (HotelBookingLine $l) => (float) ($l->own_total ?? $l->total); // before the price of a website

        if ($date > $old) {
            $types = $this->availability->byType($business->id, $old, $date, $today, $booking->id, $booking->company);
            // Nights before today have been slept in already
            $this->availability->ensureFree($booking->stays->countBy('room_type_id')->all(), $types, fn (string $night) => $night < $today);
            $added = fn (HotelBookingLine $l, string $key): float => array_sum(array_column($types[$l->room_type_id]['nights'] ?? [], $key)) * $l->rooms;
            $lines = $booking->lines->mapWithKeys(fn (HotelBookingLine $l) => [$l->id => round($cost($l) + $added($l, 'price'), 2)])->all();
            $normal = $booking->lines->mapWithKeys(fn (HotelBookingLine $l) => [$l->id => $l->normal_total === null ? null
                : round((float) $l->normal_total + $added($l, 'normal'), 2)])->all();
            $package = $booking->package_id ? HotelPackage::find($booking->package_id) : null;
            $perNight = $package
                ? (float) $package->price * $booking->lines->sum($package->charge_per === 'person' ? 'guests' : 'rooms')
                : $packageTotal / $oldNights; // the package was deleted: keep what it cost
            $packageTotal = round($packageTotal + $perNight * ($nights - $oldNights), 2);
        } else {
            $lines = $booking->lines->mapWithKeys(fn (HotelBookingLine $l) => [$l->id => round($cost($l) * $nights / $oldNights, 2)])->all();
            $normal = $booking->lines->mapWithKeys(fn (HotelBookingLine $l) => [$l->id => $l->normal_total === null ? null
                : round((float) $l->normal_total * $nights / $oldNights, 2)])->all();
            $packageTotal = round($packageTotal * $nights / $oldNights, 2);
        }

        $quote = $booking->replicate(); // a copy, so asking for a price changes nothing
        if ($booking->fromWebsite()) {
            $more = round(array_sum($lines) + $packageTotal - $booking->lines->sum($cost) - $ownPackage, 2);
            $quote->source_price = round($date > $old ? (float) $booking->source_price + $more + array_sum(array_column($booking->addOns($more), 'amount'))
                : (float) $booking->source_price * $nights / $oldNights, 2);
            if ((float) $quote->source_price < (float) $booking->source_paid) {
                $this->fail('check_out', 'The guest paid '.number_format((float) $booking->source_paid, 2)." to {$booking->sourceName()} for the whole stay. If the website gives money back, change that amount in the booking first.");
            }
        }
        $priced = $this->sources->price($quote, $booking->lines->map(fn (HotelBookingLine $l) => ['rooms' => $l->rooms, 'total' => $lines[$l->id]])->values()->all(), $packageTotal);
        $ids = $booking->lines->pluck('id')->all();

        return ['lines' => array_combine($ids, array_column($priced, 'total')), 'normal' => $normal, 'own' => array_combine($ids, array_column($priced, 'own_total')),
            'package_total' => (float) $quote->package_total, 'own_package_total' => $quote->own_package_total, 'source_price' => $quote->source_price, 'total' => (float) $quote->total];
    }

    /** Run a change on a booking in the given status, one at a time per hotel. */
    private function locked(Business $business, int $bookingId, string $status, \Closure $change): HotelBooking
    {
        return DB::transaction(function () use ($business, $bookingId, $status, $change): HotelBooking {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $booking = HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)->findOrFail($bookingId);
            if ($booking->status !== $status) {
                $this->fail('status', match ($booking->status) {
                    'checked_in'  => 'This guest is already checked in.',
                    'checked_out' => 'This guest is already checked out.',
                    'confirmed'   => 'This guest is not checked in.',
                    default       => 'This booking was cancelled.',
                });
            }
            $change($booking);

            return $booking->load(HotelBooking::PARTS);
        });
    }

    /** Open guest requests do not stop a check-out, but nobody may miss one that came in on another PC. @param list<int>|null $seen */
    private function ensureRequestsSeen(HotelBooking $booking, ?array $seen): void
    {
        if ($seen !== null && HotelGuestRequest::where('booking_id', $booking->id)->whereIn('status', ['waiting', 'given'])->whereNotIn('id', $seen)->exists()) {
            $this->fail('requests', 'A guest request was added while this window was open. Look at it, then check out.');
        }
    }

    private function ensureReady(HotelRoom $room): void
    {
        if ($room->activeStay) {
            $this->fail('rooms', "Room {$room->name} is occupied. Choose another room.");
        }
        if ($room->condition !== 'clean') {
            $this->fail('rooms', "Room {$room->name} is ".($room->condition === 'dirty' ? 'dirty. Mark it clean first.' : 'out of order. Choose another room.'));
        }
    }

    private function ensureSameTotal(float $total, float|string $seen): void
    {
        if (abs($total - (float) $seen) >= 0.01) {
            $this->fail('total', 'The price was changed while this window was open. Close it and try again.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
