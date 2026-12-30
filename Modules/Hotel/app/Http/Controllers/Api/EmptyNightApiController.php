<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelRoomType;
use Modules\Hotel\Services\HotelEmptyNightService;

/** Empty night filler: nights with free rooms, a suggested price, and the special prices in use. */
class EmptyNightApiController extends HotelApiController
{
    public function __construct(private readonly HotelEmptyNightService $nights) {}

    public function index(Request $request): JsonResponse
    {
        return $this->answer($request, $this->business($request));
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $data = $this->validatedNights($request, ['price' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999']]);
        $this->nights->setPrice($business, (int) $data['room_type_id'], $data['from'], $data['to'], (float) $data['price'], $this->today($request), $this->by($request));

        return $this->answer($request, $business);
    }

    public function remove(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $data = $this->validatedNights($request);
        $this->nights->removePrice($business, (int) $data['room_type_id'], $data['from'], $data['to']);

        return $this->answer($request, $business);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $data = $request->validate([
            'max_percent'               => ['required', 'numeric', 'min:5', 'max:90'],
            'min_prices'                => ['present', 'array'],
            'min_prices.*.room_type_id' => ['required', 'integer', 'distinct', Rule::exists('hotel_room_types', 'id')->where('business_id', $business->id)],
            'min_prices.*.price'        => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
        ], ['min_prices.*.room_type_id.exists' => 'One of the room types was deleted. Close this window and try again.'],
            ['max_percent' => 'biggest discount', 'min_prices.*.price' => 'lowest price']);
        $this->nights->saveSettings($business, (float) $data['max_percent'], $data['min_prices']);

        return $this->answer($request, $business);
    }

    /** Every change answers with the fresh list, so the window needs no second request. */
    private function answer(Request $request, Business $business): JsonResponse
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:'.HotelEmptyNightService::MAX_DAYS]])['days'] ?? 14);
        $settings = $this->nights->settings($business);

        return response()->json(['data' => [
            'max_percent' => $settings['max_percent'],
            'types'       => HotelRoomType::where('business_id', $business->id)->orderBy('price_per_night')->orderBy('name')->get()->map(fn (HotelRoomType $t) => [
                'id' => (int) $t->id, 'name' => $t->name, 'price' => (float) $t->price_per_night, 'min_price' => $settings['min_prices'][$t->id] ?? null,
            ]),
            'gaps'        => $this->nights->gaps($business, $this->today($request), $days),
        ]]);
    }

    /** @return array<string, mixed> */
    private function validatedNights(Request $request, array $more = []): array
    {
        $today = $this->today($request);
        $last = CarbonImmutable::parse($today)->addDays(HotelEmptyNightService::MAX_DAYS)->format('Y-m-d');

        return $request->validate([
            'room_type_id' => ['required', 'integer'],
            'from'         => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'to'           => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$last],
        ] + $more, ['from.after_or_equal' => 'This night has passed. Close this window and try again.'], ['price' => 'special price']);
    }
}
