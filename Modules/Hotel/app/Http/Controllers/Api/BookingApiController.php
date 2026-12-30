<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelPackage;
use Modules\Hotel\Services\HotelAvailabilityService;
use Modules\Hotel\Services\HotelBookingService;
use Modules\Pos\Models\Customer;

/** Reservations and the booking calendar. */
class BookingApiController extends HotelApiController
{
    private const PERMISSION = 'hotel_bookings';

    private const MAX_NIGHTS = 365;

    public function __construct(
        private readonly HotelBookingService $bookings,
        private readonly HotelAvailabilityService $availability,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $today = $this->today($request);
        $data = $request->validate([
            'view' => ['nullable', Rule::in(['upcoming', 'past', 'cancelled', 'all'])],
            'q'    => ['nullable', 'string', 'max:120'],
        ]);
        $view = $data['view'] ?? 'upcoming';

        $views = [
            'upcoming'  => fn (Builder $q) => $q->where('status', 'confirmed')->whereDate('check_out', '>=', $today),
            'past'      => fn (Builder $q) => $q->where('status', 'confirmed')->whereDate('check_out', '<', $today),
            'cancelled' => fn (Builder $q) => $q->where('status', '!=', 'confirmed'),
            'all'       => fn (Builder $q) => $q,
        ];
        $base = fn () => HotelBooking::where('business_id', $business->id)
            ->when($data['q'] ?? null, fn (Builder $q, string $text) => $this->search($q, $text));

        $order = $view === 'upcoming' ? 'asc' : 'desc';
        $page = $views[$view]($base())->with('lines', 'customer')->orderBy('check_in', $order)->orderBy('id', $order)->paginate(50);

        return response()->json([
            'data' => $page->getCollection()->map($this->format(...))->values(),
            'meta' => [
                'total'        => $page->total(),
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'counts'       => array_map(fn (\Closure $only) => $only($base())->count(), $views),
            ],
        ]);
    }

    /** Free rooms per type and night, with the bookings to draw on them. */
    public function calendar(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'days' => ['required', 'integer', 'min:1', 'max:62'],
        ]);
        $to = CarbonImmutable::parse($data['from'])->addDays((int) $data['days'])->format('Y-m-d');
        $types = $this->availability->forDates($business->id, $data['from'], $to, $this->today($request));
        $bookings = HotelBooking::with('lines', 'customer')->where('business_id', $business->id)->where('status', 'confirmed')
            ->staysBetween($data['from'], $to)->orderBy('check_in')->orderBy('id')->get();

        return response()->json(['data' => [
            'types' => array_map(fn (array $t) => [
                'id'    => (int) $t['type']->id,
                'name'  => $t['type']->name,
                'rooms' => $t['rooms'],
                'free'  => array_column($t['nights'], 'free'),
            ], $types),
            'bookings' => $bookings->map($this->format(...))->values(),
        ]]);
    }

    /** What can be booked for these dates, with the price of the whole stay. */
    public function availability(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $data = $request->validate($this->dateRules() + ['except' => ['nullable', 'integer']], $this->dateMessages(), $this->dateNames());
        $this->checkLength($data);
        $types = $this->availability->forDates($business->id, $data['check_in'], $data['check_out'], $this->today($request),
            isset($data['except']) ? (int) $data['except'] : null);

        return response()->json(['data' => [
            'types' => array_map(fn (array $t) => [
                'id'          => (int) $t['type']->id,
                'name'        => $t['type']->name,
                'max_guests'  => $t['type']->max_guests,
                'rooms'       => $t['rooms'],
                'free'        => max(0, min(array_column($t['nights'], 'free'))),
                'stay_price'  => round(array_sum(array_column($t['nights'], 'price')), 2), // one room, all nights
            ], $types),
            'packages' => HotelPackage::where('business_id', $business->id)->orderBy('price')->orderBy('name')->get()
                ->map(fn (HotelPackage $p) => ['id' => (int) $p->id, 'name' => $p->name, 'price' => (float) $p->price,
                    'charge_per' => $p->charge_per, 'description' => $p->description]),
        ]]);
    }

    /** Saved customers that match what is typed as the guest. */
    public function guests(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $q = $this->like($request->validate(['q' => ['required', 'string', 'max:120']])['q']);
        $guests = Customer::where('business_id', $business->id)
            ->where(fn (Builder $w) => $w->where('name', 'like', $q)->orWhere('phone', 'like', $q)->orWhere('id_number', 'like', $q))
            ->orderBy('name')->limit(6)->get();

        return response()->json(['data' => $guests->map($this->formatGuest(...))]);
    }

    public function show(Request $request, int $booking): JsonResponse
    {
        return response()->json(['data' => $this->format($this->find($this->business($request, self::PERMISSION), $booking))]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $booking = $this->bookings->save($business, $this->validated($request, $business), $this->today($request));

        return response()->json(['data' => $this->format($booking)], 201);
    }

    public function update(Request $request, int $booking): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $model = $this->find($business, $booking);

        return response()->json(['data' => $this->format(
            $this->bookings->save($business, $this->validated($request, $business), $this->today($request), $model),
        )]);
    }

    public function status(Request $request, int $booking): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $model = $this->find($business, $booking);
        $status = $request->validate(['status' => ['required', Rule::in(HotelBooking::STATUSES)]])['status'];

        return response()->json(['data' => $this->format($this->bookings->setStatus($business, $model, $status, $this->today($request)))]);
    }

    // ── Checks ──────────────────────────────────────────────────────────────
    private function find(Business $business, int $id): HotelBooking
    {
        return HotelBooking::with('lines', 'customer')->where('business_id', $business->id)->findOrFail($id);
    }

    private function like(string $text): string
    {
        return '%'.addcslashes($text, '%_\\').'%';
    }

    /** By guest name, phone or booking number ("BK-0012", "12"). */
    private function search(Builder $query, string $text): Builder
    {
        $like = $this->like($text);

        return $query->where(function (Builder $w) use ($text, $like): void {
            $w->where('guest_name', 'like', $like)->orWhere('guest_phone', 'like', $like);
            if (preg_match('/^(?:bk-?)?0*(\d{1,9})$/i', trim($text), $m)) {
                $w->orWhere('number', (int) $m[1]);
            }
        });
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Business $business): array
    {
        $data = $request->validate($this->dateRules() + [
            'lines'                => ['required', 'array', 'min:1'],
            'lines.*.room_type_id' => ['required', 'integer', 'distinct'],
            'lines.*.rooms'        => ['required', 'integer', 'min:1', 'max:1000'],
            'lines.*.guests'       => ['required', 'integer', 'min:1', 'max:10000'],
            'package_id'           => ['nullable', 'integer', Rule::exists('hotel_packages', 'id')->where('business_id', $business->id)],
            'total'                => ['required', 'numeric', 'min:0'], // what the user saw, compared with the server's own total
            'guest'                => ['required', 'array'],
            'guest.customer_id'    => ['nullable', 'integer', Rule::exists('pos_customers', 'id')->where('business_id', $business->id)],
            'guest.name'           => ['required', 'string', 'max:120'],
            'guest.phone'          => ['nullable', 'string', 'max:40'],
            'guest.email'          => ['nullable', 'email', 'max:160'],
            'guest.id_number'      => ['nullable', 'string', 'max:60'],
            'advance_amount'       => ['nullable', 'numeric', 'min:0'],
            'advance_method'       => ['nullable', Rule::requiredIf((float) $request->input('advance_amount') > 0), Rule::in(HotelBooking::PAY_METHODS)],
            'notes'                => ['nullable', 'string', 'max:1000'],
        ], $this->dateMessages() + [
            'lines.required'           => 'Choose at least one room.',
            'package_id.exists'        => 'This package was deleted. Choose another one.',
            'guest.customer_id.exists' => 'This guest was deleted from Customers. Enter the guest again.',
        ], $this->dateNames() + [
            'lines.*.rooms'   => 'number of rooms',
            'lines.*.guests'  => 'number of guests',
            'guest.name'      => 'guest name',
            'guest.phone'     => 'phone number',
            'guest.email'     => 'email',
            'guest.id_number' => 'ID or passport number',
            'advance_method'  => 'payment method',
        ]);
        $this->checkLength($data);

        return $data;
    }

    /** @return array<string, list<string>> */
    private function dateRules(): array
    {
        return [
            'check_in'  => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
        ];
    }

    /** @return array<string, string> */
    private function dateMessages(): array
    {
        return ['check_out.after' => 'The departure must be after the arrival.'];
    }

    /** @return array<string, string> */
    private function dateNames(): array
    {
        return ['check_in' => 'arrival date', 'check_out' => 'departure date'];
    }

    /** @param array<string, mixed> $data */
    private function checkLength(array $data): void
    {
        if (CarbonImmutable::parse($data['check_in'])->diffInDays($data['check_out']) > self::MAX_NIGHTS) {
            throw ValidationException::withMessages(['check_out' => 'A stay can be '.self::MAX_NIGHTS.' nights at most.']);
        }
    }

    /** The hotel's own date, sent by the app: the server runs on UTC, so the two can be a day apart. */
    private function today(Request $request): string
    {
        $server = CarbonImmutable::today();
        $sent = (string) $request->input('today');

        return in_array($sent, [$server->subDay()->format('Y-m-d'), $server->addDay()->format('Y-m-d')], true) ? $sent : $server->format('Y-m-d');
    }

    // ── Answers ─────────────────────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function format(HotelBooking $b): array
    {
        return [
            'id'             => (int) $b->id,
            'reference'      => sprintf('BK-%04d', $b->number),
            'status'         => $b->status,
            'check_in'       => $b->check_in->format('Y-m-d'),
            'check_out'      => $b->check_out->format('Y-m-d'),
            'guest'          => $b->customer ? $this->formatGuest($b->customer)
                : ['customer_id' => null, 'name' => $b->guest_name, 'phone' => $b->guest_phone, 'email' => null, 'id_number' => null],
            'lines'          => $b->lines->map(fn (HotelBookingLine $l) => [
                'room_type_id' => $l->room_type_id,
                'type_name'    => $l->type_name,
                'rooms'        => $l->rooms,
                'guests'       => $l->guests,
                'total'        => (float) $l->total,
            ])->values(),
            'package_id'     => $b->package_id,
            'package_name'   => $b->package_name,
            'package_total'  => (float) $b->package_total,
            'total'          => (float) $b->total,
            'advance_amount' => (float) $b->advance_amount,
            'advance_method' => $b->advance_method,
            'notes'          => $b->notes,
        ];
    }

    /** @return array<string, mixed> */
    private function formatGuest(Customer $c): array
    {
        return ['customer_id' => (int) $c->id, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'id_number' => $c->id_number];
    }
}
