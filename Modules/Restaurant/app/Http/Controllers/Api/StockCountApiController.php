<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Services\StockCountService;

class StockCountApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function store(Request $request, StockCountService $counts): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) return $business;

        $data = $request->validate([
            'client_ref'            => ['required', 'uuid'],
            'notes'                 => ['nullable', 'string', 'max:500'],
            'items'                 => ['required', 'array', 'min:1', 'max:2000'],
            'items.*.ingredient_id' => ['required', 'integer', 'distinct', Rule::exists('restaurant_ingredients', 'id')->where('business_id', $business->id)],
            'items.*.counted'       => ['required', 'numeric', 'min:0', 'max:99999999'],
            // How long ago the number was typed. Not a time: the clocks of tills are often wrong.
            'items.*.seconds_ago'   => ['required', 'integer', 'min:0', 'max:2592000'],
        ], ['items.*.ingredient_id.exists' => 'An ingredient on this count was deleted. Close the count and open it again.']);

        $count = $counts->save($business, $data['client_ref'], $data['items'], $data['notes'] ?? null, $request->user()?->name);

        return response()->json(['data' => $counts->summary($count)], 201);
    }
}
