<?php

namespace Modules\Hotel\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelStay;

/** The hotel right now, for the Overview tab. $today is the hotel's own date (Y-m-d). */
class HotelOverviewService
{
    /** Lines in the lists of who comes and who leaves next. */
    private const NEXT = 5;

    public function __construct(private readonly HotelAlertService $alerts) {}

    /** Only numbers, no names: everybody who can open the tab sees this. @return array{rooms: array<string, int>, guests: array<string, int>} */
    public function numbers(Business $business): array
    {
        $rooms = HotelRoom::with('activeStay')->where('business_id', $business->id)->get();
        [$occupied, $empty] = $rooms->partition(fn (HotelRoom $r) => $r->activeStay !== null);
        $inside = $this->inside($business);

        return [
            'rooms' => [
                'total'        => $rooms->count(),
                'occupied'     => $occupied->count(),
                'free'         => $empty->where('condition', '!=', 'out_of_order')->count(), // dirty ones too
                'ready'        => $empty->where('condition', 'clean')->count(),
                'out_of_order' => $empty->where('condition', 'out_of_order')->count(),
            ],
            'guests' => [
                'people'   => (int) HotelBookingLine::whereIn('booking_id', (clone $inside)->select('id'))->sum('guests'),
                'bookings' => $inside->count(),
            ],
        ];
    }

    /** Who comes and who leaves: how many today, late ones included, and the next few. @return array<string, mixed> */
    public function moves(Business $business, string $today): array
    {
        $rows = fn (Builder $query) => $query->with('customer', 'lines', 'stays')->orderBy('guest_name')->limit(self::NEXT)->get()->map(fn (HotelBooking $b) => [
            'id'        => (int) $b->id,
            'reference' => HotelBooking::reference($b->number),
            'name'      => $this->name($b),
            'status'    => $b->status,
            'check_in'  => $b->check_in->format('Y-m-d'),
            'check_out' => $b->check_out->format('Y-m-d'),
            'guests'    => (int) $b->lines->sum('guests'),
            'rooms'     => $b->status === 'checked_in' ? 'Room '.$this->rooms($b)->pluck('room_name')->join(', ')
                : $b->lines->map(fn (HotelBookingLine $l) => "$l->rooms x $l->type_name")->join(', '),
        ])->values();
        $coming = HotelBooking::where('business_id', $business->id)->where('status', 'confirmed')->whereDate('check_out', '>', $today);

        return $this->alerts->desk($business, $today) + [
            'arriving' => $rows($coming->orderBy('check_in')),
            'leaving'  => $rows($this->inside($business)->orderBy('check_out')),
        ];
    }

    /** @return array{to_clean: int, problems: int} */
    public function housekeeping(Business $business, string $today): array
    {
        return $this->alerts->housekeeping($business, $today);
    }

    /** The guests in the hotel with their contact details, every room for the drawing, and the money still to collect. @return array<string, mixed> */
    public function desk(Business $business, string $today): array
    {
        $bookings = $this->inside($business)->with(HotelBooking::PARTS)->orderBy('guest_name')->get();

        return [
            'requests' => $this->alerts->requests($business, $today)['waiting'],
            'to_pay'   => round($bookings->sum(fn (HotelBooking $b) => max(0, $b->guestPart() - $b->paid())), 2),
            'guests'   => $bookings->map(fn (HotelBooking $b) => [
                'booking_id' => (int) $b->id,
                'reference'  => HotelBooking::reference($b->number),
                'name'       => $this->name($b),
                'email'      => $b->customer?->email,
                'phone'      => $b->customer ? $b->customer->phone : $b->guest_phone,
                'check_in'   => $b->check_in->format('Y-m-d'),
                'check_out'  => $b->check_out->format('Y-m-d'),
                'guests'     => (int) $b->lines->sum('guests'),
                'rooms'      => $this->rooms($b)->map(fn (HotelStay $s) => [
                    'room_id' => $s->room_id,
                    'name'    => $s->room_name,
                    'guests'  => $this->guestsIn($b, $s),
                ])->values(),
            ])->values(),
            'rooms'    => HotelRoom::with('activeStay', 'roomType')->where('business_id', $business->id)->get()
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->map(fn (HotelRoom $r) => [
                    'id'         => (int) $r->id,
                    'name'       => $r->name,
                    'floor'      => $r->floor,
                    'type_name'  => $r->roomType?->name,
                    'condition'  => $r->condition,
                    'booking_id' => $r->activeStay?->booking_id,
                ])->values(),
        ];
    }

    private function inside(Business $business): Builder
    {
        return HotelBooking::where('business_id', $business->id)->where('status', 'checked_in');
    }

    private function name(HotelBooking $booking): string
    {
        return (string) ($booking->customer?->name ?? $booking->guest_name);
    }

    /** The rooms the guest is in now. @return Collection<int, HotelStay> */
    private function rooms(HotelBooking $booking): Collection
    {
        return $booking->stays->whereNull('left_on')->sortBy('room_name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * How many guests sleep in this room. A booking only says how many there are for each room type,
     * so with several rooms of a type it is only known when there is one guest for each. Null: not known.
     */
    private function guestsIn(HotelBooking $booking, HotelStay $stay): ?int
    {
        $rooms = $this->rooms($booking);
        if ($rooms->count() === 1) {
            return (int) $booking->lines->sum('guests');
        }
        $type = fn (HotelStay $s) => $s->price_type_id ?? $s->room_type_id;
        $lines = $booking->lines->where('room_type_id', $type($stay));
        $count = $rooms->filter(fn (HotelStay $s) => $type($s) === $type($stay))->count();
        $guests = (int) $lines->sum('guests');

        return match (true) {
            $lines->isEmpty() || (int) $lines->sum('rooms') !== $count => null,
            $count === 1       => $guests,
            $guests === $count => 1,
            default            => null,
        };
    }
}
