<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelCompany;
use Modules\Hotel\Models\HotelCompanyPrice;
use Modules\Hotel\Models\HotelRoomType;
use Modules\Hotel\Services\HotelCompanyService;
use Modules\Pos\Models\Sale;

/** Travel agents and companies, and what they pay for a room. */
class CompanyApiController extends HotelApiController
{
    private const PERMISSION = 'hotel_companies';

    public function __construct(private readonly HotelCompanyService $companies) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        // What each one has not paid yet, invoiced or not
        $owed = Sale::where('business_id', $business->id)->whereIn('pos_customer_id', HotelCompany::where('business_id', $business->id)->whereNotNull('pos_customer_id')->select('pos_customer_id'))
            ->where('payment_method', Sale::PAYMENT_CREDIT)->where('status', Sale::STATUS_COMPLETED)
            ->groupBy('pos_customer_id')->selectRaw('pos_customer_id, SUM(total - amount_paid) as owed')->pluck('owed', 'pos_customer_id');

        return response()->json(['data' => [
            'companies' => HotelCompany::with(['prices', 'customer'])->withCount('bookings')->where('business_id', $business->id)
                ->orderByDesc('is_active')->orderBy('name')->get()->map(fn (HotelCompany $c) => $this->format($c) + ['owed' => round((float) ($owed[$c->pos_customer_id] ?? 0), 2)]),
            'types'     => HotelRoomType::where('business_id', $business->id)->orderBy('price_per_night')->orderBy('name')->get()
                ->map(fn (HotelRoomType $t) => ['id' => (int) $t->id, 'name' => $t->name, 'price' => (float) $t->price_per_night]),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);

        return response()->json(['data' => $this->format($this->companies->save($business, $this->validated($request, $business)))], 201);
    }

    public function update(Request $request, int $company): JsonResponse
    {
        $business = $this->business($request, self::PERMISSION);
        $model = $this->find($business, $company);

        return response()->json(['data' => $this->format($this->companies->save($business, $this->validated($request, $business, $company), $model))]);
    }

    public function destroy(Request $request, int $company): JsonResponse
    {
        $this->companies->delete($this->find($this->business($request, self::PERMISSION), $company));

        return response()->json(['data' => null]);
    }

    private function find(Business $business, int $id): HotelCompany
    {
        return HotelCompany::where('business_id', $business->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Business $business, ?int $id = null): array
    {
        $text = fn (int $max) => ['nullable', 'string', "max:$max"];

        return $request->validate([
            'name'             => ['required', 'string', 'max:100', Rule::unique('hotel_companies', 'name')->where('business_id', $business->id)->ignore($id)],
            'kind'             => ['required', Rule::in(HotelCompany::KINDS)],
            'is_active'        => ['required', 'boolean'],
            'contact_person'   => $text(100),
            'phone'            => $text(40),
            'email'            => ['nullable', 'email', 'max:150'],
            'address'          => $text(255),
            'tax_number'       => $text(60),
            'notes'            => $text(500),
            'discount_percent' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'credit_limit'     => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
            'pay_days'         => ['required', 'integer', 'min:0', 'max:365'],
            'prices'                    => ['present', 'array'],
            'prices.*.room_type_id'     => ['required', 'integer', 'distinct', Rule::exists('hotel_room_types', 'id')->where('business_id', $business->id)],
            'prices.*.price_per_night'  => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999'],
        ], [
            'name.unique'                  => 'You already have an agent or company with this name.',
            'prices.*.room_type_id.exists' => 'One of the room types was deleted. Close this window and try again.',
        ], ['discount_percent' => 'discount', 'pay_days' => 'days to pay', 'prices.*.price_per_night' => 'price per night']);
    }

    /** @return array<string, mixed> */
    private function format(HotelCompany $c): array
    {
        $limit = $c->customer ? $c->customer->credit_limit : $c->credit_limit; // it can be changed in Customers too

        return $c->only(['name', 'kind', 'is_active', 'contact_person', 'phone', 'email', 'address', 'tax_number', 'notes', 'pay_days']) + [
            'id'               => (int) $c->id,
            'discount_percent' => (float) $c->discount_percent,
            'credit_limit'     => $limit === null ? null : (float) $limit,
            'bookings'         => (int) $c->bookings_count,
            'prices'           => $c->prices->map(fn (HotelCompanyPrice $p) => ['room_type_id' => $p->room_type_id, 'price_per_night' => (float) $p->price_per_night])->values(),
        ];
    }
}
