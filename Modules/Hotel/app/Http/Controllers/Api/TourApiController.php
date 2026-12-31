<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelTour;
use Modules\Hotel\Models\HotelTourCompany;
use Modules\Hotel\Models\HotelTourPayment;
use Modules\Hotel\Models\HotelTourService;
use Modules\Hotel\Services\HotelTourCompanyService;
use Modules\Hotel\Services\HotelTourDeskService;

/** Tour and taxi desk: bookings for guests, the list of services, and the companies with their balance. */
class TourApiController extends HotelApiController
{
    private const VIEWS = ['booked', 'done', 'cancelled'];

    public function __construct(private readonly HotelTourDeskService $desk, private readonly HotelTourCompanyService $companies) {}

    // ── Bookings for guests ─────────────────────────────────────────────────
    public function index(Request $request): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate(['view' => ['nullable', Rule::in(self::VIEWS)], 'q' => ['nullable', 'string', 'max:120']]);
        $view = $data['view'] ?? 'booked';
        $base = fn () => HotelTour::where('business_id', $business->id)->when($data['q'] ?? null, function (Builder $q, string $text): void {
            $like = $this->like($text);
            $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('driver', 'like', $like)
                ->orWhere('driver_phone', 'like', $like)->orWhere('vehicle_number', 'like', $like)
                ->orWhereHas('company', fn (Builder $c) => $c->where('name', 'like', $like))
                ->orWhereHas('booking', fn (Builder $b) => $this->matching($b, $text)));
        });
        $order = $view === 'booked' ? 'asc' : 'desc';
        // Without a time first in the day
        $page = $this->pageOf($base()->where('status', $view)->with('company', 'booking.customer', 'booking.stays', 'booking.lines')
            ->orderBy('service_date', $order)->orderBy('service_time', $order)->orderBy('id', $order), $request);

        return response()->json([
            'data' => $page->getCollection()->map($this->format(...))->values(),
            'meta' => $this->pageMeta($page) + [
                'counts' => array_combine(self::VIEWS, array_map(fn (string $v) => $base()->where('status', $v)->count(), self::VIEWS))],
        ]);
    }

    /** Guests in the hotel and coming ones, whose bill is still open. */
    public function guests(Request $request): JsonResponse
    {
        $business = $this->staff($request);
        $q = $request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? null;
        $bookings = HotelBooking::with('customer', 'stays', 'lines')->where('business_id', $business->id)
            ->where(fn (Builder $w) => $w->whereIn('status', ['checked_in', 'confirmed'])->orWhere('bill_reopened', true))
            ->when($q, fn (Builder $w, string $text) => $w->where(fn (Builder $m) => $this->matching($m, $text)))
            ->orderByRaw("CASE WHEN status = 'checked_in' THEN 0 ELSE 1 END")->orderBy('check_in')->orderBy('id')->limit(30)->get();

        return response()->json(['data' => $bookings->map($this->guest(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate(['booking_id' => ['required', 'integer'], 'service_id' => ['required', 'integer']] + $this->detailRules(), $this->messages(), $this->names());

        return $this->answer($this->desk->book($business, $data, $this->by($request)), 201);
    }

    public function update(Request $request, int $tour): JsonResponse
    {
        $business = $this->staff($request);

        return $this->answer($this->desk->change($business, $tour, $request->validate($this->detailRules(), $this->messages(), $this->names()), $this->by($request)));
    }

    public function status(Request $request, int $tour): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(self::VIEWS)],
            'reason' => ['nullable', 'required_if:status,cancelled', 'string', 'max:200'],
        ], ['reason.required_if' => 'Enter a reason.']);

        return $this->answer($this->desk->setStatus($business, $tour, $data['status'], $data['reason'] ?? null, $this->today($request), $this->by($request)));
    }

    // ── Services ────────────────────────────────────────────────────────────
    public function services(Request $request): JsonResponse
    {
        $id = $this->staff($request)->id;

        return response()->json(['data' => [
            'services'  => HotelTourService::with('company')->where('business_id', $id)->orderBy('name')->get()->map($this->formatService(...)),
            'companies' => HotelTourCompany::where('business_id', $id)->orderBy('name')->pluck('name'),
        ]]);
    }

    public function storeService(Request $request): JsonResponse
    {
        $business = $this->staff($request);

        return response()->json(['data' => $this->formatService($this->companies->saveService($business, $this->validatedService($request)))], 201);
    }

    public function updateService(Request $request, int $service): JsonResponse
    {
        $business = $this->staff($request);
        $model = HotelTourService::where('business_id', $business->id)->findOrFail($service);

        return response()->json(['data' => $this->formatService($this->companies->saveService($business, $this->validatedService($request), $model))]);
    }

    public function destroyService(Request $request, int $service): JsonResponse
    {
        HotelTourService::where('business_id', $this->staff($request)->id)->findOrFail($service)->delete();

        return response()->json(['success' => true]);
    }

    // ── Companies ───────────────────────────────────────────────────────────
    public function companies(Request $request): JsonResponse
    {
        $business = $this->staff($request);
        $balances = $this->companies->balances($business);

        return response()->json(['data' => HotelTourCompany::withCount('services')->where('business_id', $business->id)->orderBy('name')->get()
            ->map(fn (HotelTourCompany $c) => $this->formatCompany($c, $balances))]);
    }

    /** One company with its last payments. */
    public function company(Request $request, int $company): JsonResponse
    {
        return $this->companyAnswer($this->staff($request), $company);
    }

    /** All payments of one company, page by page, the newest first. */
    public function payments(Request $request, int $company): JsonResponse
    {
        $page = $this->pageOf(HotelTourCompany::where('business_id', $this->staff($request)->id)->findOrFail($company)->payments()->latest('id'), $request);

        return response()->json(['data' => $page->getCollection()->map($this->formatPayment(...))->values(), 'meta' => $this->pageMeta($page)]);
    }

    public function storeCompany(Request $request): JsonResponse
    {
        $business = $this->staff($request);
        $company = HotelTourCompany::create(['business_id' => $business->id] + $this->validatedCompany($request, $business));

        return $this->companyAnswer($business, $company->id, 201);
    }

    public function updateCompany(Request $request, int $company): JsonResponse
    {
        $business = $this->staff($request);
        $model = HotelTourCompany::where('business_id', $business->id)->findOrFail($company);
        $model->update($this->validatedCompany($request, $business, $model->id));

        return $this->companyAnswer($business, $company);
    }

    public function destroyCompany(Request $request, int $company): JsonResponse
    {
        $this->companies->deleteCompany(HotelTourCompany::where('business_id', $this->staff($request)->id)->findOrFail($company));

        return response()->json(['success' => true]);
    }

    public function pay(Request $request, int $company): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate([
            'direction' => ['required', Rule::in(['paid', 'received'])],
            'amount'    => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999'],
            'method'    => ['required', Rule::in(array_keys(HotelBooking::PAY_METHODS))],
            'note'      => ['nullable', 'string', 'max:200'],
            'balance'   => ['required', 'numeric'],
        ], [], ['method' => 'payment method']);
        $this->companies->pay($business, $company, $data, $this->user($request, $business), $this->by($request));

        return $this->companyAnswer($business, $company);
    }

    // ── Checks ──────────────────────────────────────────────────────────────
    private function detailRules(): array
    {
        return [
            'service_date' => ['required', 'date_format:Y-m-d', 'after:-1 year', 'before:+2 years'],
            'service_time' => ['nullable', 'date_format:H:i'],
            'people'       => ['required', 'integer', 'min:1', 'max:500'],
            'pickup'       => ['nullable', 'string', 'max:150'],
            'driver'       => ['nullable', 'string', 'max:200'],
            'driver_phone' => ['nullable', 'string', 'max:40'],
            'vehicle_number' => ['nullable', 'string', 'max:40'],
            'notes'        => ['nullable', 'string', 'max:500'],
            'price'        => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'pay_by'       => ['required', Rule::in(HotelTour::PAY_BY)],
        ];
    }

    private function messages(): array
    {
        return ['service_date.*' => 'Check the date.', 'service_time.*' => 'Check the time.'];
    }

    private function names(): array
    {
        return ['people' => 'number of people', 'pickup' => 'pickup place', 'driver' => 'driver name', 'driver_phone' => 'driver phone', 'vehicle_number' => 'vehicle number', 'pay_by' => 'way to pay'];
    }

    /** @return array<string, mixed> */
    private function validatedService(Request $request): array
    {
        $percent = $request->input('commission_type') === 'percent';

        return $request->validate([
            'name'             => ['required', 'string', 'max:80'],
            'kind'             => ['required', Rule::in(array_keys(HotelTourService::KINDS))],
            'company'          => ['required', 'string', 'max:100'],
            'price'            => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'charge_per'       => ['required', Rule::in(HotelTourService::CHARGE_PER)],
            'commission_type'  => ['required', Rule::in(HotelTourService::COMMISSION_TYPES)],
            'commission_value' => ['required', 'numeric', 'decimal:0,2', 'min:0', $percent ? 'max:100' : 'lte:price'],
        ], ['commission_value.max' => 'The commission cannot be more than 100%.', 'commission_value.lte' => 'The commission cannot be more than the price.'], ['commission_value' => 'commission']);
    }

    /** @return array<string, mixed> */
    private function validatedCompany(Request $request, Business $business, ?int $id = null): array
    {
        $text = fn (int $max) => ['nullable', 'string', "max:$max"];
        $date = ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];

        return $request->validate([
            'name'                 => ['required', 'string', 'max:100', Rule::unique('hotel_tour_companies', 'name')->where('business_id', $business->id)->ignore($id)],
            'phone'                => ['required', 'string', 'max:40'],
            'contact_person'       => $text(100),
            'emergency_phone'      => $text(40),
            'whatsapp'             => $text(40),
            'email'                => ['nullable', 'email', 'max:150'],
            'address'              => $text(255),
            'registration_number'  => $text(60),
            'licence_number'       => $text(60),
            'licence_expires_on'   => $date,
            'insurance_company'    => $text(100),
            'insurance_number'     => $text(60),
            'insurance_expires_on' => $date,
            'bank_details'         => $text(500),
            'notes'                => $text(500),
            'status'               => ['required', Rule::in(HotelTourCompany::STATUSES)],
        ], [
            'name.unique' => 'You already have a company with this name.',
            'licence_expires_on.*' => 'Check the licence expiry date.', 'insurance_expires_on.*' => 'Check the insurance expiry date.',
        ], ['phone' => 'phone number', 'whatsapp' => 'WhatsApp number', 'insurance_number' => 'policy number']);
    }

    private function staff(Request $request): Business
    {
        return $this->business($request, 'hotel_tours');
    }

    /** Bookings by guest, phone, room or number (BK-0004 or 4). */
    private function matching(Builder $query, string $text): void
    {
        $like = $this->like($text);
        $query->where('guest_name', 'like', $like)->orWhere('guest_phone', 'like', $like)
            ->orWhereHas('stays', fn (Builder $s) => $s->where('room_name', 'like', $like));
        if (preg_match('/^(?:bk-?)?0*(\d{1,9})$/i', trim($text), $m)) {
            $query->orWhere('number', (int) $m[1]);
        }
    }

    private function like(string $text): string
    {
        return '%'.addcslashes(trim($text), '%_\\').'%';
    }

    // ── Answers ─────────────────────────────────────────────────────────────
    private function answer(HotelTour $tour, int $code = 200): JsonResponse
    {
        return response()->json(['data' => $this->format($tour->load('company', 'booking.customer', 'booking.stays', 'booking.lines'))], $code);
    }

    private function companyAnswer(Business $business, int $id, int $code = 200): JsonResponse
    {
        $company = HotelTourCompany::withCount('services')->where('business_id', $business->id)->findOrFail($id);
        $payments = $company->payments()->latest('id')->paginate(20, ['*'], 'page', 1); // the other pages: payments()

        return response()->json(['data' => $this->formatCompany($company, $this->companies->balances($business, $id)) + [
            'payments'      => $payments->getCollection()->map($this->formatPayment(...))->values(),
            'payments_meta' => $this->pageMeta($payments),
        ]], $code);
    }

    /** @return array<string, mixed> */
    private function formatPayment(HotelTourPayment $p): array
    {
        return ['amount' => (float) $p->amount, 'method' => $p->method, 'note' => $p->note, 'by' => $p->user_name, 'at' => $p->paid_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function format(HotelTour $t): array
    {
        return [
            'id'           => (int) $t->id,
            'booking'      => $this->guest($t->booking),
            'name'         => $t->name,
            'kind'         => $t->kind,
            'company'      => $t->company->name,
            'company_phone' => $t->company->phone,
            'safety'       => $t->company->safety(),
            'charge_per'   => $t->charge_per,
            'commission_type'  => $t->commission_type,
            'commission_value' => (float) $t->commission_value,
            'service_date' => $t->service_date->format('Y-m-d'),
            'service_time' => $t->service_time,
            'people'       => $t->people,
            'pickup'       => $t->pickup,
            'driver'       => $t->driver,
            'driver_phone' => $t->driver_phone,
            'vehicle_number' => $t->vehicle_number,
            'notes'        => $t->notes,
            'price'        => (float) $t->price,
            'commission'   => (float) $t->commission,
            'pay_by'       => $t->pay_by,
            'status'       => $t->status,
            'cancel_reason' => $t->cancel_reason,
            'by'           => $t->user_name,
        ];
    }

    /** @return array<string, mixed> */
    private function guest(HotelBooking $b): array
    {
        return [
            'id'        => (int) $b->id,
            'reference' => HotelBooking::reference($b->number),
            'name'      => $b->customer?->name ?? $b->guest_name,
            'phone'     => $b->customer?->phone ?? $b->guest_phone,
            'rooms'     => $b->stays->pluck('room_name')->unique()->sort(SORT_NATURAL)->join(', '),
            'guests'    => (int) $b->lines->sum('guests'),
            'status'    => $b->status,
            'check_in'  => $b->check_in->format('Y-m-d'),
            'check_out' => $b->check_out->format('Y-m-d'),
        ];
    }

    /** @return array<string, mixed> */
    private function formatService(HotelTourService $s): array
    {
        return ['id' => (int) $s->id, 'name' => $s->name, 'kind' => $s->kind, 'company' => $s->company->name, 'safety' => $s->company->safety(), 'price' => (float) $s->price,
            'charge_per' => $s->charge_per, 'commission_type' => $s->commission_type, 'commission_value' => (float) $s->commission_value];
    }

    /** @return array<string, mixed> */
    private function formatCompany(HotelTourCompany $c, array $balances): array
    {
        return ['id' => (int) $c->id, 'name' => $c->name, 'services' => (int) $c->services_count] + $c->safety() + $c->only(HotelTourCompany::DETAILS)
            + ($balances[$c->id] ?? ['to_pay' => 0.0, 'to_get' => 0.0, 'paid' => 0.0, 'received' => 0.0, 'balance' => 0.0]);
    }
}
