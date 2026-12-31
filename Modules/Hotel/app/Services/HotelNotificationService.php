<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelTour;
use Modules\Pos\Models\PosNotification;
use Modules\Pos\Services\PosNotificationService;

/** The hotel alerts in the bell of the app: new bookings right away, the rest while they are true. */
class HotelNotificationService
{
    /** Who sees what: any one of the permissions is enough. */
    private const PERMISSIONS = [
        PosNotification::TYPE_HOTEL_BOOKING_NEW    => ['hotel_bookings'],
        PosNotification::TYPE_HOTEL_ARRIVAL_LATE   => ['hotel_bookings', 'hotel_front_desk'],
        PosNotification::TYPE_HOTEL_CHECKOUT_LATE  => ['hotel_bookings', 'hotel_front_desk'],
        PosNotification::TYPE_HOTEL_TOUR_NEW       => ['hotel_tours'],
        PosNotification::TYPE_HOTEL_TOUR_SOON      => ['hotel_tours'],
        PosNotification::TYPE_HOTEL_TOUR_NO_DRIVER => ['hotel_tours'],
        PosNotification::TYPE_HOTEL_TOUR_NOT_DONE  => ['hotel_tours'],
    ];

    private const SYNC_SECONDS = 50; // the app asks every minute

    private const SOON_MINUTES = 60;

    private const NOT_DONE_DAYS = 30;

    private const LIMIT = 50; // alerts of one kind

    /** @param callable(string): bool $can the permission check of a staff member @return list<string> */
    public static function hiddenTypes(callable $can): array
    {
        return array_keys(array_filter(self::PERMISSIONS, fn (array $any) => array_filter($any, $can) === []));
    }

    /** A room was booked. Never stops the booking when it fails. */
    public function bookingMade(Business $business, HotelBooking $booking, ?int $userId): void
    {
        rescue(function () use ($business, $booking, $userId): void {
            $this->put($business, PosNotification::TYPE_HOTEL_BOOKING_NEW, collect([$this->bookingAlert($booking, 'New room booking',
                [$this->guest($booking), $this->day($booking->check_in).' - '.$this->day($booking->check_out), $booking->lines->map(fn ($l) => "{$l->rooms} x {$l->type_name}")->join(', ')],
                ['user_id' => $userId])]));
            $this->toursMade($business, HotelTour::where('booking_id', $booking->id)->get(), $userId);
        });
    }

    /** Tours or taxis were booked. */
    public function toursMade(Business $business, Collection $tours, ?int $userId): void
    {
        rescue(fn () => $this->put($business, PosNotification::TYPE_HOTEL_TOUR_NEW, $tours->map(fn (HotelTour $t) => $this->tourAlert($t, "New booking: {$t->name}",
            [$this->guest($t->booking), $this->when($t), $t->pickup ? "Pickup: {$t->pickup}" : null], ['user_id' => $userId]))));
    }

    /** What is true now. An alert goes away by itself when the work is done. $till: the timezone of the PC that asks. */
    public function sync(Business $business, ?string $till): void
    {
        $tz = $this->timezone($business, $till);
        if ($tz === null || ! Cache::add("hotel_notif_synced_{$business->id}", 1, self::SYNC_SECONDS)) {
            return; // without the hotel's own time an alert would come at a wrong hour
        }
        rescue(function () use ($business, $tz): void {
            if (! $business->hasFeature('hotel_management')) {
                PosNotification::where('business_id', $business->id)->whereIn('type', array_keys(self::PERMISSIONS))->delete();

                return;
            }
            $this->syncTours($business, CarbonImmutable::now($tz));
            $this->syncGuests($business, CarbonImmutable::now($tz)->format('Y-m-d'));
        });
    }

    private function syncTours(Business $business, CarbonImmutable $now): void
    {
        $today = $now->format('Y-m-d');
        $tomorrow = $now->addDay()->format('Y-m-d');
        $booked = fn () => HotelTour::with('company', 'booking.customer', 'booking.stays')->where('business_id', $business->id)->where('status', 'booked');
        $next = $booked()->whereDate('service_date', '>=', $today)->whereDate('service_date', '<=', $tomorrow)
            ->orderBy('service_date')->orderBy('service_time')->orderBy('id')->get();
        // Without a time: the whole day
        $at = fn (HotelTour $t) => CarbonImmutable::parse($t->service_date->format('Y-m-d').' '.($t->service_time ?: '23:59'), $now->getTimezone());

        $this->put($business, PosNotification::TYPE_HOTEL_TOUR_SOON, $next
            ->filter(fn (HotelTour $t) => $t->service_time && $at($t)->betweenIncluded($now, $now->addMinutes(self::SOON_MINUTES)))
            ->map(fn (HotelTour $t) => $this->tourAlert($t, "{$t->name} at ".$at($t)->format('g:i A'),
                [$this->guest($t->booking), $this->rooms($t->booking), $t->pickup ? "Pickup: {$t->pickup}" : null, $this->driver($t) ? 'Driver: '.$this->driver($t) : 'No driver added'])), true);

        $this->put($business, PosNotification::TYPE_HOTEL_TOUR_NO_DRIVER, $next
            ->filter(fn (HotelTour $t) => ! $this->driver($t) && $at($t)->greaterThanOrEqualTo($now))
            ->map(fn (HotelTour $t) => $this->tourAlert($t, "No driver for {$t->name}",
                [$this->guest($t->booking), $this->when($t), trim("Call {$t->company->name} {$t->company->phone}")])), true);

        $this->put($business, PosNotification::TYPE_HOTEL_TOUR_NOT_DONE, $booked()->whereDate('service_date', '<', $today)
            ->whereDate('service_date', '>=', $now->subDays(self::NOT_DONE_DAYS)->format('Y-m-d'))->latest('service_date')->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (HotelTour $t) => $this->tourAlert($t, "{$t->name} is not marked as done", [$this->guest($t->booking), $this->when($t), 'Mark it as done or cancel it'])), true);
    }

    /** The same guests as "Not arrived yet" and "Should have left" in Reservations. */
    private function syncGuests(Business $business, string $today): void
    {
        $guests = fn (string $status) => HotelBooking::with('customer', 'stays')->where('business_id', $business->id)->where('status', $status);

        $this->put($business, PosNotification::TYPE_HOTEL_ARRIVAL_LATE, $guests('confirmed')->whereDate('check_in', '<', $today)
            ->whereDate('check_out', '>=', $today)->latest('check_in')->limit(self::LIMIT)->get()
            ->map(fn (HotelBooking $b) => $this->bookingAlert($b, $this->guest($b).' has not arrived', ['Expected on '.$this->day($b->check_in)])), true);

        $this->put($business, PosNotification::TYPE_HOTEL_CHECKOUT_LATE, $guests('checked_in')->whereDate('check_out', '<', $today)
            ->latest('check_out')->limit(self::LIMIT)->get()
            ->map(fn (HotelBooking $b) => $this->bookingAlert($b, $this->guest($b).' should have left', ['Departure was '.$this->day($b->check_out), $this->rooms($b)])), true);
    }

    /** @param bool $only take away the alerts of this kind that are not in the list any more */
    private function put(Business $business, string $type, Collection $alerts, bool $only = false): void
    {
        app(PosNotificationService::class)->putAlerts($business, $type, str_starts_with($type, 'hotel_tour') ? 'hotel_tour' : 'hotel_booking', $alerts->values()->all(), $only);
    }

    /** @param list<string|null> $parts @return array{id: int, title: string, message: string, payload: array<string, mixed>} */
    private function tourAlert(HotelTour $t, string $title, array $parts, array $more = []): array
    {
        return ['id' => (int) $t->id, 'title' => $title, 'message' => $this->join($parts),
            'payload' => ['booking_id' => $t->booking_id, 'tour_id' => (int) $t->id, 'on' => trim($t->service_date->format('Y-m-d').' '.$t->service_time)] + $more];
    }

    /** @param list<string|null> $parts @return array{id: int, title: string, message: string, payload: array<string, mixed>} */
    private function bookingAlert(HotelBooking $b, string $title, array $parts, array $more = []): array
    {
        return ['id' => (int) $b->id, 'title' => $title, 'message' => $this->join([...$parts, HotelBooking::reference($b->number)]),
            'payload' => ['booking_id' => (int) $b->id, 'on' => $b->check_in->format('Y-m-d').' '.$b->check_out->format('Y-m-d')] + $more];
    }

    private function join(array $parts): string
    {
        return implode(' · ', array_filter($parts));
    }

    private function guest(HotelBooking $b): string
    {
        return $b->customer?->name ?? (string) $b->guest_name;
    }

    private function rooms(HotelBooking $b): ?string
    {
        $names = $b->stays->pluck('room_name')->unique()->sort(SORT_NATURAL)->join(', ');

        return $names === '' ? null : "Room $names";
    }

    private function driver(HotelTour $t): string
    {
        return trim("{$t->driver} {$t->driver_phone}");
    }

    private function day(\DateTimeInterface $date): string
    {
        return $date->format('j M');
    }

    private function when(HotelTour $t): string
    {
        return $this->day($t->service_date).($t->service_time ? ', '.date('g:i A', strtotime($t->service_time)) : '');
    }

    /** The business's own timezone, else the one of the PC. Null when neither is known. */
    private function timezone(Business $business, ?string $till): ?string
    {
        $known = \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC);
        foreach ([$business->getSetting('business.timezone', ''), $till] as $tz) {
            if (is_string($tz) && in_array(trim($tz), $known, true)) {
                return trim($tz);
            }
        }

        return null;
    }
}
