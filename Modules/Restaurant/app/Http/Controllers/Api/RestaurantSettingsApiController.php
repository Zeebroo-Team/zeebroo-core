<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Services\RestaurantSettingsService;

class RestaurantSettingsApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function __construct(private readonly RestaurantSettingsService $settings) {}

    public function show(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return response()->json(['error' => 'Business not found'], 404);
        }

        return response()->json(['data' => $this->settings->get($business)]);
    }

    public function update(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return response()->json(['error' => 'Business not found'], 404);
        }

        $data = $request->validate([
            'service_charge'          => ['sometimes', 'array'],
            'service_charge.dine_in'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            'service_charge.takeaway' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'service_charge.delivery' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'service_charge.room_service' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_rule_ids'            => ['sometimes', 'array'],
            'tax_rule_ids.*'          => ['string', 'max:36'],
            'stations'                => ['sometimes', 'array', 'max:' . RestaurantSettingsService::MAX_STATIONS],
            'stations.*.id'           => ['nullable', 'string', 'max:36'],
            'stations.*.name'         => ['required', 'string', 'max:40'],
            'stations.*.category_ids'   => ['nullable', 'array'],
            'stations.*.category_ids.*' => ['integer'],
            'customer_copy'           => ['sometimes', 'string', 'in:' . implode(',', RestaurantSettingsService::CUSTOMER_COPY_MODES)],
            'bill_print'              => ['sometimes', 'string', 'in:' . implode(',', RestaurantSettingsService::BILL_PRINT_MODES)],
            'kitchen_print'           => ['sometimes', 'string', 'in:' . implode(',', RestaurantSettingsService::KITCHEN_PRINT_MODES)],
        ], [
            'stations.*.name.required' => 'Every station needs a name.',
        ]);

        return response()->json(['data' => $this->settings->save($business, $data)]);
    }
}
