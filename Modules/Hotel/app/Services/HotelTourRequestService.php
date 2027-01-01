<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelStay;
use Modules\Hotel\Models\HotelTour;
use Modules\Hotel\Models\HotelTourService;
use Modules\Restaurant\Services\MenuDesignService;

/**
 * A tour or taxi that a guest asks for on the guest page. It is a guest request of the kind "tour" until the
 * staff accept it. Only then it becomes a booking in Tours & Taxi, and the price can go on the bill.
 */
class HotelTourRequestService
{
    /** Requests of one guest that nobody has answered yet. */
    public const WAITING_MAX = 3;

    public const PEOPLE_MAX = 50;

    /** How far ahead a guest who stays long can choose. */
    private const DAYS_MAX = 60;

    /** The same request again within this time is the guest tapping twice, or a lost answer. */
    private const SAME_SECONDS = 120;

    public function __construct(
        private readonly HotelTourDeskService $desk,
        private readonly HotelBillPdfService $pdf,
        private readonly MenuDesignService $clock,
    ) {}

    /** What guests can ask for: all services, but never of a blocked provider. @return Collection<int, HotelTourService> */
    public function offered(Business $business): Collection
    {
        return $this->offers($business)->orderBy('name')->get();
    }

    public function hasOffers(Business $business): bool
    {
        return $this->offers($business)->exists();
    }

    // ── The guest ───────────────────────────────────────────────────────────

    /** What the guest can choose. Without the provider and the commission. @return array<string, mixed> */
    public function choices(Business $business, HotelStay $stay, ?string $timezone): array
    {
        $today = $this->now($business, $timezone)->startOfDay();
        $days = [];
        foreach (range(0, $this->daysLeft($stay, $today)) as $n) {
            $day = $today->addDays($n);
            $days[] = ['value' => $day->format('Y-m-d'), 'label' => match ($n) { 0 => 'Today, ', 1 => 'Tomorrow, ', default => $day->format('D ') }.$day->format('j M')];
        }

        return [
            'services' => $this->offered($business)->map(fn (HotelTourService $s) => [
                'id' => (int) $s->id, 'name' => $s->name, 'price' => (float) $s->price, 'per_person' => $s->charge_per === 'person',
            ])->values(),
            'days'   => $days,
            'people' => $stay->booking->stays()->count() === 1 ? min(self::PEOPLE_MAX, max(1, (int) $stay->booking->lines()->sum('guests'))) : 1,
            'most'   => self::PEOPLE_MAX,
            'money'  => $this->pdf->moneyParts($business),
        ];
    }

    /**
     * Save what a guest asks for. The price comes from the hotel's list, never from the phone.
     *
     * @param array{service_id: int, date: string, time: string, people: int, pickup: ?string, note: ?string, price: float} $data price: what the guest saw
     */
    public function place(Business $business, HotelStay $stay, array $data, ?string $timezone): void
    {
        $service = $this->offers($business)->find($data['service_id']) ?? $this->fail('service_id', 'This is not offered any more. Choose another one.');
        $price = round((float) $service->price * ($service->charge_per === 'person' ? $data['people'] : 1), 2);
        if (abs($price - $data['price']) >= 0.01) {
            $this->fail('price', 'The price is different now. Look at the new price and send it again.');
        }
        $now = $this->now($business, $timezone);
        $last = $now->startOfDay()->addDays($this->daysLeft($stay, $now->startOfDay()))->format('Y-m-d');
        if ($data['date'] > $last) {
            $this->fail('date', 'Choose a day before you leave the hotel.');
        }
        if ("{$data['date']} {$data['time']}" <= $now->format('Y-m-d H:i')) {
            $this->fail('time', 'This time has passed. Choose a later time.');
        }
        $tour = ['service_id' => (int) $service->id, 'service_date' => $data['date'], 'service_time' => $data['time'], 'people' => $data['people'], 'pickup' => $data['pickup']];

        DB::transaction(function () use ($business, $stay, $service, $tour, $price, $data): void {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $stay = HotelStay::with('booking')->findOrFail($stay->id);
            if ($stay->left_on || $stay->booking->status !== 'checked_in') {
                $this->fail('service_id', 'Your stay has ended. Please call reception.');
            }
            $waiting = $this->query($business)->where('stay_id', $stay->id)->fromRoomAndNew()->get();
            if ($waiting->contains(fn (HotelGuestRequest $r) => $r->tour == $tour && $r->note === $data['note'] && $r->created_at->gt(now()->subSeconds(self::SAME_SECONDS)))) {
                return; // it is here already
            }
            if ($waiting->count() >= self::WAITING_MAX) {
                $this->fail('service_id', 'Please wait until your last requests are answered, or call reception.');
            }
            HotelGuestRequest::create([
                'business_id' => $business->id, 'booking_id' => $stay->booking_id, 'stay_id' => $stay->id, 'room_name' => $stay->room_name,
                'name' => $service->name, 'kind' => HotelGuestRequest::TOUR, 'price' => $price, 'quantity' => 1, 'note' => $data['note'], 'status' => 'waiting',
                'asked_by' => 'Guest', 'from_guest' => true, 'tour' => $tour,
            ]);
        });
    }

    /**
     * What the guest sees of each request: the answer, and the driver when there is one.
     *
     * @param Collection<int, HotelGuestRequest> $requests
     * @return array<int, array{status: string, lines: list<string>}> by request id
     */
    public function progress(Business $business, Collection $requests): array
    {
        $asked = $requests->where('kind', HotelGuestRequest::TOUR);
        $ids = $asked->pluck('hotel_tour_id')->filter()->all();
        $tours = $ids ? HotelTour::whereIn('id', $ids)->get()->keyBy('id') : collect();

        return $asked->mapWithKeys(function (HotelGuestRequest $r) use ($business, $tours): array {
            $tour = $tours->get($r->hotel_tour_id);
            $status = match (true) {
                $r->status === 'waiting'   => 'sent',
                $r->status === 'cancelled' => 'declined',
                default => ['booked' => 'booked', 'done' => 'done'][$tour?->status] ?? 'cancelled',
            };
            $lines = $this->lines($r, $tour);
            if (! in_array($status, ['declined', 'cancelled'], true)) {
                $price = (float) ($tour?->price ?? $r->price);
                $lines[] = $price <= 0 ? 'Free' : 'Price: '.$this->pdf->money($business, $price).match ($tour?->pay_by) { 'room' => ' - goes on your bill', 'direct' => ' - pay the driver or guide', default => '' };
            }
            if ($status === 'booked' && ($driver = array_filter([$tour->driver, $tour->driver_phone, $tour->vehicle_number]))) {
                $lines[] = 'Driver: '.implode(', ', $driver);
            }

            return [$r->id => compact('status', 'lines')];
        })->all();
    }

    // ── The staff ───────────────────────────────────────────────────────────

    /** Requests that wait for an answer, the oldest first. @return Collection<int, HotelGuestRequest> */
    public function waiting(Business $business): Collection
    {
        return $this->query($business)->with(['booking.customer', 'stay'])->fromRoomAndNew()->orderBy('id')->limit(100)->get();
    }

    /** @param Collection<int, HotelGuestRequest> $requests @return list<array<string, mixed>> */
    public function format(Business $business, Collection $requests): array
    {
        $services = HotelTourService::with('company')->where('business_id', $business->id)->whereIn('id', $requests->map(fn (HotelGuestRequest $r) => $r->tour['service_id']))->get()->keyBy('id');

        return $requests->map(function (HotelGuestRequest $r) use ($services): array {
            $service = $services->get($r->tour['service_id']);

            return [
                'id'        => (int) $r->id,
                'room_name' => $r->roomName(),
                'guest'     => (string) ($r->booking->customer?->name ?? $r->booking->guest_name),
                'name'      => $r->name,
                'kind'      => $service?->kind ?? 'other',
                'company'   => $service?->company->name, // null: the service was deleted
                'company_phone' => $service?->company->phone,
                'safety'    => $service?->company->safety(),
                'note'      => $r->note,
                'price'     => (float) $r->price,
                'asked_at'  => $r->created_at?->toIso8601String(),
            ] + $r->tour;
        })->values()->all();
    }

    /** The request in words. @return list<string> */
    public function lines(HotelGuestRequest $r, ?HotelTour $tour = null): array
    {
        // The staff can change the day or the time after it is booked
        $t = $tour ? ['service_date' => $tour->service_date->format('Y-m-d')] + $tour->only(['service_time', 'people', 'pickup']) : ($r->tour ?? []);
        if (! $t) {
            return [];
        }

        return array_values(array_filter([
            CarbonImmutable::parse($t['service_date'])->format('D j M').($t['service_time'] ? ' at '.CarbonImmutable::parse($t['service_time'])->format('g:i A') : ''),
            $t['people'].($t['people'] === 1 ? ' person' : ' people'),
            $t['pickup'] ? "Pickup: {$t['pickup']}" : null,
        ]));
    }

    /**
     * From now on it is a booking in Tours & Taxi like any other.
     *
     * @param array{price?: float|string|null, pay_by?: ?string} $data empty from an older app: the price the guest saw, on the room bill
     */
    public function accept(Business $business, int $id, array $data, string $today, ?string $by): HotelTour
    {
        return DB::transaction(function () use ($business, $id, $data, $today, $by): HotelTour {
            $request = $this->toAnswer($business, $id);
            if ($request->booking->status !== 'checked_in') {
                $this->fail('request', 'This guest has left the hotel. Decline this request.');
            }
            if ($request->tour['service_date'] < $today) {
                $this->fail('request', 'The day of this request has passed. Decline it and call the guest.');
            }
            if (! $this->offers($business)->whereKey($request->tour['service_id'])->exists()) {
                $this->fail('request', 'This service was deleted or its provider is blocked. Decline this request and call the guest.');
            }
            $tour = $this->desk->book($business, $request->tour + [
                'booking_id' => $request->booking_id, 'notes' => $request->note, 'price' => $data['price'] ?? $request->price, 'pay_by' => $data['pay_by'] ?? 'room',
            ], $by);
            $this->close($request, 'done', $by, ['accepted_at' => now(), 'accepted_by' => $by, 'hotel_tour_id' => $tour->id, 'price' => $tour->price]);

            return $tour;
        });
    }

    public function decline(Business $business, int $id, ?string $by): void
    {
        DB::transaction(fn () => $this->close($this->toAnswer($business, $id), 'cancelled', $by));
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    private function offers(Business $business): Builder
    {
        return HotelTourService::where('business_id', $business->id)->whereHas('company', fn (Builder $q) => $q->where('status', '!=', 'blocked'));
    }

    private function now(Business $business, ?string $timezone): CarbonImmutable
    {
        return CarbonImmutable::instance($this->clock->now($business, $timezone));
    }

    /** Up to the day the guest leaves: that is the day of the airport taxi. Only today for a guest who stays too long. */
    private function daysLeft(HotelStay $stay, CarbonImmutable $today): int
    {
        $left = (int) CarbonImmutable::parse($today->format('Y-m-d'))->diffInDays(CarbonImmutable::parse($stay->booking->check_out->format('Y-m-d')), false);

        return min(self::DAYS_MAX, max(0, $left));
    }

    private function query(Business $business): Builder
    {
        return HotelGuestRequest::where('business_id', $business->id)->where('kind', HotelGuestRequest::TOUR);
    }

    /** Two people can click at the same time: only the first one counts. Call inside a transaction. */
    private function toAnswer(Business $business, int $id): HotelGuestRequest
    {
        Business::whereKey($business->id)->lockForUpdate()->first();
        $request = $this->query($business)->with('stay', 'booking')->findOrFail($id);
        if ($request->status !== 'waiting') {
            $this->fail('request', $request->status === 'cancelled' ? 'This request was declined already.' : 'This request was accepted already.');
        }

        return $request;
    }

    /** @param array<string, mixed> $more */
    private function close(HotelGuestRequest $request, string $status, ?string $by, array $more = []): void
    {
        $room = $request->roomName(); // before the status changes
        $request->update($more + ['status' => $status, 'room_name' => $room, 'closed_at' => now(), 'closed_by' => $by]);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
