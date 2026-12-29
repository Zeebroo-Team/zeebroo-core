<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Services\OutsourceStockService;
use Modules\Restaurant\Services\SoldOutService;

class SoldOutApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function __construct(private readonly SoldOutService $soldOut) {}

    /** Small on purpose: every till and kitchen screen reads it every 15 seconds. */
    public function index(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) return $business;

        return response()->json([
            'data'  => $this->soldOut->current($business),
            // Outsourced dishes: what is left of each, for the tills (they ask every few seconds)
            'stock' => (object) app(OutsourceStockService::class)->levels($business),
        ]);
    }

    public function dishes(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) return $business;

        return response()->json(['data' => $this->soldOut->dishes($business)]);
    }

    public function update(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['message' => 'Dish not found.'], 404);
        }

        $data = $request->validate([
            'sold_out' => ['required', 'boolean'],
            'until'    => ['nullable', 'date', 'after:now'],
        ]);
        $this->soldOut->set($menuItem, (bool) $data['sold_out'], $data['until'] ?? null);

        return response()->json(['data' => $this->soldOut->current($business)]);
    }
}
