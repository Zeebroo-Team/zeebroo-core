<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Services\KitchenDisplayService;

/**
 * Kitchen Display settings for the desktop app.
 *
 * GET /restaurant/kitchen-display  settings + the kitchen stations
 * PUT /restaurant/kitchen-display  save (cleaned by the service)
 */
class KitchenDisplayApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function __construct(private readonly KitchenDisplayService $display) {}

    public function show(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return response()->json(['error' => 'Business not found'], 404);
        }

        return response()->json(['data' => $this->display->payload($business)]);
    }

    public function update(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return response()->json(['error' => 'Business not found'], 404);
        }
        $this->abortUnlessPerm($request, $business, 'rst_kitchen');

        $data = $request->validate([
            'theme'   => ['sometimes', 'array'],
            'tickets' => ['sometimes', 'array'],
            'orders'  => ['sometimes', 'array'],
            'orders.types' => ['sometimes', 'array', 'min:1'],
            'timer'   => ['sometimes', 'array'],
            'refresh' => ['sometimes', 'integer'],
        ], [
            'orders.types.min' => 'Pick at least one order type to show.',
        ]);

        $this->display->update($business, $request->only(array_keys($data)));

        return response()->json(['data' => $this->display->payload($business), 'message' => 'Kitchen display saved.']);
    }
}
