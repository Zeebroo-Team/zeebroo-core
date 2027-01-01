<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Hotel\Services\HotelFoodOrderService;

/** Food that guests order on the guest page. The front desk and the restaurant till can both answer. */
class FoodOrderApiController extends HotelApiController
{
    public function __construct(private readonly HotelFoodOrderService $food) {}

    public function index(Request $request): JsonResponse
    {
        return $this->answer($this->staff($request));
    }

    public function accept(Request $request, int $food): JsonResponse
    {
        $business = $this->staff($request);
        $order = $this->food->accept($business, $food, $this->by($request));

        return $this->answer($business, ['ticket' => $this->food->ticket($order)]);
    }

    public function decline(Request $request, int $food): JsonResponse
    {
        $business = $this->staff($request);
        $this->food->decline($business, $food, $this->by($request));

        return $this->answer($business);
    }

    private function staff(Request $request): Business
    {
        return $this->business($request, 'hotel_front_desk', 'rst_pos');
    }

    /** What is still waiting, and after Accept the order for the kitchen ticket. */
    private function answer(Business $business, array $more = []): JsonResponse
    {
        return response()->json(['data' => ['waiting' => $this->food->waiting($business)->map($this->food->format(...))] + $more]);
    }
}
