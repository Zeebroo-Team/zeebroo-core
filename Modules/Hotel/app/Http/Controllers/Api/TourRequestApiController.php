<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelTour;
use Modules\Hotel\Services\HotelNotificationService;
use Modules\Hotel\Services\HotelTourRequestService;

/** Tours and taxis that guests ask for on the guest page. The front desk and the tour desk can both answer. */
class TourRequestApiController extends HotelApiController
{
    public function __construct(private readonly HotelTourRequestService $tours, private readonly HotelNotificationService $alerts) {}

    public function index(Request $request): JsonResponse
    {
        return $this->answer($this->staff($request));
    }

    public function accept(Request $request, int $ask): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate([
            'price'  => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'],
            'pay_by' => ['required', Rule::in(HotelTour::PAY_BY)],
        ], ['price.*' => 'Enter the price. Use 0 when it is free.'], ['pay_by' => 'way to pay']);
        $tour = $this->tours->accept($business, $ask, $data, $this->today($request), $this->by($request));
        $this->alerts->toursMade($business, collect([$tour]), $request->user()?->id);

        return $this->answer($business);
    }

    public function decline(Request $request, int $ask): JsonResponse
    {
        $business = $this->staff($request);
        $this->tours->decline($business, $ask, $this->by($request));

        return $this->answer($business);
    }

    private function staff(Request $request): Business
    {
        return $this->business($request, 'hotel_front_desk', 'hotel_tours');
    }

    /** What is still waiting. */
    private function answer(Business $business): JsonResponse
    {
        return response()->json(['data' => ['waiting' => $this->tours->format($business, $this->tours->waiting($business))]]);
    }
}
