<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Http\Controllers\Api\Concerns\FormatsBookings;
use Modules\Hotel\Http\Controllers\Api\Concerns\ValidatesTours;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelCompany;
use Modules\Hotel\Models\HotelPackage;
use Modules\Hotel\Services\HotelAvailabilityService;
use Modules\Hotel\Services\HotelBookingService;
use Modules\Hotel\Services\HotelCurrencyService;
use Modules\Hotel\Services\HotelNotificationService;
use Modules\Hotel\Services\HotelSettingsService;
use Modules\Pos\Models\Customer;

/** Reservations and the booking calendar. */
class BookingApiController extends HotelApiController
{
    use FormatsBookings;
    use ValidatesTours;

    private const PERMISSION = 'hotel_bookings';

    /** Staff at the front desk book walk-in guests with these too. */
    private const DESK = ['hotel_bookings', 'hotel_front_desk'];

    private const GUEST_MESSAGES = ['guest.birth_date.*' => 'Check the date of birth.'];

    private const GUEST_NAMES = [
        'guest.name'      => 'guest name',
        'guest.phone'     => 'phone number',
        'guest.email'     => 'email',
        'guest.id_number' => 'ID or passport number',
        'guest.nationality' => 'nationality',
        'guest.birth_date' => 'date of birth',
        'guest.address'   => 'address',
        'vehicle_number'  => 'vehicle number',
    ];

    public function __construct(
        private readonly HotelBookingService $bookings,
        private readonly HotelAvailabilityService $availability,
        private readonly HotelSettingsService $settings,
        private readonly HotelCurrencyService $currencies,
        private readonly HotelNotificationService $alerts,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $today = $this->today($request);
        $data = $request->validate([
            'view' => ['nullable', Rule::in(['upcoming', 'past', 'cancelled', 'all'])],
            'q'    => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', Rule::in(array_keys(HotelBooking::SOURCES))],
        ]);
        $view = $data['view'] ?? 'upcoming';

        $views = [
            'upcoming'  => fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('status', 'checked_in')
                ->orWhere(fn (Builder $o) => $o->where('status', 'confirmed')->whereDate('check_out', '>=', $today))),
            'past'      => fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('status', 'checked_out')
                ->orWhere(fn (Builder $o) => $o->where('status', 'confirmed')->whereDate('check_out', '<', $today))),
            'cancelled' => fn (Builder $q) => $q->whereIn('status', ['cancelled', 'no_show']),
            'all'       => fn (Builder $q) => $q,
        ];
        $base = fn () => HotelBooking::where('business_id', $business->id)
            ->when($data['source'] ?? null, fn (Builder $q, string $source) => $q->where('source', $source))
            ->when($data['q'] ?? null, fn (Builder $q, string $text) => $this->search($q, $text));

        $order = $view === 'upcoming' ? 'asc' : 'desc';
        $page = $this->pageOf($views[$view]($base())->with(HotelBooking::PARTS)->orderBy('check_in', $order)->orderBy('id', $order), $request);

        return response()->json([
            'data' => $page->getCollection()->map(fn (HotelBooking $b) => $this->format($b, $today))->values(),
            'meta' => $this->pageMeta($page) + [
                'counts' => array_map(fn (\Closure $only) => $only($base())->count(), $views),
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
        $today = $this->today($request);
        $to = CarbonImmutable::parse($data['from'])->addDays((int) $data['days'])->format('Y-m-d');
        $types = $this->availability->forDates($business->id, $data['from'], $to, $today);
        $bookings = HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)->whereIn('status', ['confirmed', 'checked_in', 'checked_out'])
            ->staysBetween($data['from'], $to)->orderBy('check_in')->orderBy('id')->get();

        return response()->json(['data' => [
            'types' => array_map(fn (array $t) => [
                'id'      => (int) $t['type']->id,
                'name'    => $t['type']->name,
                'rooms'   => $t['rooms'],
                'free'    => array_column($t['nights'], 'free'),
                'special' => array_column($t['nights'], 'special'), // special price per night, or null
            ], $types),
            'bookings' => $bookings->map(fn (HotelBooking $b) => $this->format($b, $today))->values(),
        ]]);
    }

    /** What can be booked for these dates, with the price of the whole stay. */
    public function availability(Request $request): JsonResponse
    {
        $business = $this->business($request, ...self::DESK);
        $data = $request->validate($this->dateRules() + ['except' => ['nullable', 'integer'], 'company_id' => ['nullable', 'integer']], $this->dateMessages(), $this->dateNames());
        $this->checkLength($data);
        $except = isset($data['except']) ? (int) $data['except'] : null;
        $current = $except ? HotelBooking::where('business_id', $business->id)->whereKey($except)->value('company_id') : null;
        // The ones to choose from. A booking may keep a company that is not used any more
        $companies = HotelCompany::with('prices')->where('business_id', $business->id)
            ->where(fn (Builder $q) => $q->where('is_active', true)->when($current, fn (Builder $o) => $o->orWhere('id', $current)))->orderBy('name')->get();
        // An older app does not send the company: the booking keeps its own
        $company = $companies->firstWhere('id', (int) (array_key_exists('company_id', $data) ? $data['company_id'] : $current));
        $types = $this->availability->forDates($business->id, $data['check_in'], $data['check_out'], $this->today($request), $except, $company);

        return response()->json(['data' => [
            'types' => array_map(fn (array $t) => [
                'id'          => (int) $t['type']->id,
                'name'        => $t['type']->name,
                'max_guests'  => $t['type']->max_guests,
                'included_guests'   => $t['type']->included_guests ?? $t['type']->max_guests, // in the room price
                'extra_guest_price' => (float) $t['type']->extra_guest_price, // per extra guest and night, 0: free
                'rooms'       => $t['rooms'],
                'free'        => max(0, min(array_column($t['nights'], 'free'))),
                'stay_price'  => round(array_sum(array_column($t['nights'], 'price')), 2), // one room, all nights
                'normal_price' => round(array_sum(array_column($t['nights'], 'normal')), 2), // the same without a company or special price
                'is_special'  => array_filter(array_column($t['nights'], 'special'), fn (?float $p) => $p !== null) !== [],
                'is_company'  => reset($t['nights'])['company'] !== null, // the company has its own price for this type
                'seasons'     => array_values(array_unique(array_filter(array_column($t['nights'], 'season')))), // whose prices the normal price has
            ], $types),
            'companies'  => $companies->map(fn (HotelCompany $c) => ['id' => (int) $c->id, 'name' => $c->name])->values(),
            'company_id' => $company ? (int) $company->id : null, // whose prices these are
            'rates'    => $this->settings->rates($business), // what a new booking is charged on top
            'currencies' => (object) $this->currencies->rates($business), // for an advance in USD or EUR
            'packages' => HotelPackage::where('business_id', $business->id)->orderBy('price')->orderBy('name')->get()
                ->map(fn (HotelPackage $p) => ['id' => (int) $p->id, 'name' => $p->name, 'price' => (float) $p->price,
                    'charge_per' => $p->charge_per, 'description' => $p->description]),
        ]]);
    }

    /** The services a guest pays for, to add to a price on the phone. Tours and taxis have their own endpoint and permission. */
    public function priceItems(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);

        return response()->json(['data' => HotelChargeItem::where('business_id', $business->id)->orderBy('name')->get()
            ->reject(fn (HotelChargeItem $i) => in_array($i->kind, ['free', 'lend'], true))->values() // nothing to charge
            ->map(fn (HotelChargeItem $i) => ['id' => (int) $i->id, 'name' => $i->name, 'price' => (float) $i->price])]);
    }

    /** Saved customers that match what is typed as the guest. */
    public function guests(Request $request): JsonResponse
    {
        $business = $this->business($request, ...self::DESK);
        $q = $this->like($request->validate(['q' => ['required', 'string', 'max:120']])['q']);
        $guests = Customer::where('business_id', $business->id)
            ->where(fn (Builder $w) => $w->where('name', 'like', $q)->orWhere('phone', 'like', $q)->orWhere('id_number', 'like', $q))
            ->orderBy('name')->limit(6)->get();

        return response()->json(['data' => $guests->map($this->formatGuest(...))]);
    }

    public function show(Request $request, int $booking): JsonResponse
    {
        return response()->json(['data' => $this->format($this->find($this->business($request, ...self::DESK), $booking), $this->today($request))]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->business($request, ...self::DESK);
        $today = $this->today($request);
        $data = $this->validated($request, $business) + $request->validate([
            'tours'              => ['nullable', 'array', 'max:20'], // taxis and tours booked in the same call
            'tours.*.service_id' => ['required', 'integer'],
            'charges'            => ['nullable', 'array', 'max:100'], // services from the hotel's list
            'charges.*.item_id'  => ['required', 'integer', 'distinct'],
            'charges.*.quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'discount'           => ['nullable', 'array'],
            'discount.type'      => ['required_with:discount', Rule::in(HotelBooking::DISCOUNT_TYPES)],
            'discount.value'     => ['required_with:discount', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999'],
            'discount.reason'    => ['required_with:discount', 'string', 'max:200'],
        ] + $this->tourRules('tours.*.'), $this->tourMessages('tours.*.'), $this->tourNames('tours.*.')
            + ['discount.value' => 'discount', 'discount.reason' => 'reason for the discount']);
        if (! empty($data['discount'])) {
            $this->business($request, 'hotel_discount'); // the same as on the bill
        }
        if (! empty($data['tours'])) {
            $this->business($request, 'hotel_tours');
        }
        if ($data['check_in'] !== $today || ($data['source']['key'] ?? 'direct') !== 'direct') {
            $this->business($request, self::PERMISSION); // the front desk alone books walk-in guests only
        }

        $booking = $this->bookings->save($business, $data, $today, $this->user($request, $business));
        $this->alerts->bookingMade($business, $booking, $request->user()?->id);

        return response()->json(['data' => $this->format($booking, $today)], 201);
    }

    public function update(Request $request, int $booking): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $model = $this->find($business, $booking);

        $today = $this->today($request);

        return response()->json(['data' => $this->format($this->bookings->save($business, $this->validated($request, $business), $today, $this->user($request, $business), $model), $today)]);
    }

    /** Correct the guest details only. Works after check-in and check-out too. */
    public function guest(Request $request, int $booking): JsonResponse
    {
        $business = $this->business($request, ...self::DESK);
        $model = $this->find($business, $booking);
        $data = $request->validate($this->guestRules(), self::GUEST_MESSAGES, self::GUEST_NAMES);

        return response()->json(['data' => $this->format($this->bookings->updateGuest($business, $model, $data), $this->today($request))]);
    }

    public function status(Request $request, int $booking): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $model = $this->find($business, $booking);
        $data = $request->validate([
            'status'         => ['required', Rule::in(HotelBooking::STATUSES)],
            'advance'        => ['nullable', Rule::in(['give_back', 'keep'])], // for a cancelled booking that has payments
            'advance_method' => ['nullable', 'required_if:advance,give_back', Rule::in(array_keys(HotelBooking::PAY_METHODS))],
            'advance_currency' => ['nullable', Rule::in(HotelCurrencyService::CODES)], // to give back in
            'paid_total'     => ['nullable', 'required_with:advance', 'numeric'], // what the user saw
            'website_kept'   => ['nullable', 'numeric', 'decimal:0,2', 'min:0'], // the website still pays this to the hotel
        ], [], ['advance_method' => 'payment method', 'website_kept' => 'amount from the website']);

        $today = $this->today($request);

        return response()->json(['data' => $this->format($this->bookings->setStatus($business, $model, $data, $today, $this->user($request, $business)), $today)]);
    }

    // ── Checks ──────────────────────────────────────────────────────────────
    private function find(Business $business, int $id): HotelBooking
    {
        return HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)->findOrFail($id);
    }

    private function like(string $text): string
    {
        return '%'.addcslashes($text, '%_\\').'%';
    }

    /** By guest name, phone, company, website booking number or booking number ("BK-0012", "12"). */
    private function search(Builder $query, string $text): Builder
    {
        $like = $this->like($text);

        return $query->where(function (Builder $w) use ($text, $like): void {
            $w->where('guest_name', 'like', $like)->orWhere('guest_phone', 'like', $like)->orWhere('source_ref', 'like', $like)->orWhere('source_name', 'like', $like)
                ->orWhereHas('company', fn (Builder $c) => $c->where('name', 'like', $like));
            if (preg_match('/^(?:bk-?)?0*(\d{1,9})$/i', trim($text), $m)) {
                $w->orWhere('number', (int) $m[1]);
            }
        });
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Business $business): array
    {
        $data = $request->validate($this->dateRules() + $this->guestRules() + $this->sourceRules() + [
            'lines'                => ['required', 'array', 'min:1'],
            'lines.*.room_type_id' => ['required', 'integer', 'distinct'],
            'lines.*.rooms'        => ['required', 'integer', 'min:1', 'max:1000'],
            'lines.*.guests'       => ['required', 'integer', 'min:1', 'max:10000'],
            'lines.*.charge_extra' => ['nullable', 'boolean'], // charge guests above the ones in the room price
            'package_id'           => ['nullable', 'integer', Rule::exists('hotel_packages', 'id')->where('business_id', $business->id)],
            'company_id'           => ['nullable', 'integer'], // checked in the service: a booking may keep one that is not used any more
            'bill_to'              => ['nullable', Rule::in(HotelBooking::BILL_TO)],
            'total'                => ['required', 'numeric', 'min:0'], // what the user saw, compared with the server's own total
            'bill_total'           => ['nullable', 'numeric', 'min:0'], // the same with service charge, tax and the tours on the bill, for a new booking
            'guest.customer_id'    => ['nullable', 'integer', Rule::exists('pos_customers', 'id')->where('business_id', $business->id)],
            'advance_amount'       => ['nullable', 'numeric', 'min:0'],
            'advance_currency'     => ['nullable', Rule::in(HotelCurrencyService::CODES)], // of the advance; empty: own currency
            'rate'                 => ['nullable', 'numeric'], // what the user saw
            'given'      => ['nullable', 'numeric', 'decimal:0,2', 'min:0'], // USD or EUR the guest hands over, when it is more
            'change'     => ['nullable', 'numeric', 'min:0'], // what the user saw
            'advance_method'       => ['nullable', Rule::requiredIf((float) $request->input('advance_amount') > 0), Rule::in(array_keys(HotelBooking::PAY_METHODS))],
        ], $this->dateMessages() + self::GUEST_MESSAGES + self::SOURCE_MESSAGES + [
            'lines.required'           => 'Choose at least one room.',
            'package_id.exists'        => 'This package was deleted. Choose another one.',
            'guest.customer_id.exists' => 'This guest was deleted from Customers. Enter the guest again.',
        ], $this->dateNames() + self::GUEST_NAMES + self::SOURCE_NAMES + [
            'lines.*.rooms'   => 'number of rooms',
            'lines.*.guests'  => 'number of guests',
            'advance_method'  => 'payment method',
        ]);
        $this->checkLength($data);

        return $data;
    }

    /** @return array<string, list<string>> */
    private function guestRules(): array
    {
        return [
            'guest'                => ['required', 'array'],
            'guest.name'           => ['required', 'string', 'max:120'],
            'guest.phone'          => ['nullable', 'string', 'max:40'],
            'guest.email'          => ['nullable', 'email', 'max:160'],
            'guest.id_number'      => ['nullable', 'string', 'max:60'],
            'guest.nationality'    => ['nullable', 'string', 'max:80'],
            'guest.birth_date'     => ['nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before:tomorrow'],
            'guest.address'        => ['nullable', 'string', 'max:255'],
            'vehicle_number'       => ['nullable', 'string', 'max:40'],
            'notes'                => ['nullable', 'string', 'max:1000'],
        ];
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
        if (CarbonImmutable::parse($data['check_in'])->diffInDays($data['check_out']) > HotelBooking::MAX_NIGHTS) {
            throw ValidationException::withMessages(['check_out' => 'A stay can be '.HotelBooking::MAX_NIGHTS.' nights at most.']);
        }
    }
}
