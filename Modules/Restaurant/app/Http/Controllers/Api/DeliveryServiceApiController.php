<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Services\DeliveryServiceCatalog;

/** Own Delivery, Uber Eats, PickMe Food and the services the business adds. */
class DeliveryServiceApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function __construct(private readonly DeliveryServiceCatalog $services) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return response()->json(['error' => 'Business not found'], 404);
        }

        return response()->json(['data' => $this->services->all($business)]);
    }

    /** Saves the whole list. */
    public function update(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return response()->json(['error' => 'Business not found'], 404);
        }

        $data = $request->validate([
            'services'                        => ['required', 'array', 'min:1', 'max:' . DeliveryServiceCatalog::MAX],
            'services.*.id'                   => ['nullable', 'string', 'max:36'],
            'services.*.name'                 => ['required', 'string', 'max:40'],
            'services.*.is_active'            => ['required', 'boolean'],
            'services.*.file_manager_file_id' => ['nullable', 'integer', Rule::exists('file_manager_files', 'id')->where('business_id', $business->id)],
            'default_id'                      => ['nullable', 'string', 'max:36'],
        ], [
            'services.max'                           => 'You can have up to ' . DeliveryServiceCatalog::MAX . ' delivery services.',
            'services.*.name.required'               => 'Every delivery service needs a name.',
            'services.*.name.max'                    => 'Keep the name under 40 letters.',
            'services.*.file_manager_file_id.exists' => 'That image was deleted. Choose another one.',
        ]);

        return response()->json(['data' => $this->services->save($business, $data['services'], $data['default_id'] ?? null)]);
    }
}
