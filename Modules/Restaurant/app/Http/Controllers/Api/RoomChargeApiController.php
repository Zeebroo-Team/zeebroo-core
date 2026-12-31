<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Hotel\Services\HotelRestaurantService;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;

/** "Room" in the restaurant payment window: the bill goes to a hotel guest who pays at check-out. */
class RoomChargeApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function __construct(private readonly HotelRestaurantService $rooms) {}

    /** Only room and guest name: the cashier does not see the hotel booking. */
    public function rooms(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);

        return $business instanceof Business ? response()->json(['data' => $this->rooms->rooms($business)]) : $business;
    }

    public function charge(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return $business;
        }
        $data = $request->validate([
            'order_ids'   => ['required', 'array', 'min:1', 'max:30'],
            'order_ids.*' => ['integer', 'distinct'],
            'stay_id'     => ['required', 'integer'],
            'total'       => ['required', 'numeric'],
            'today'       => ['nullable', 'date_format:Y-m-d'],
        ], ['stay_id.required' => 'Choose a room.']);

        // The till's own date; the server runs on UTC, so the two can be a day apart
        $server = CarbonImmutable::today();
        $today  = isset($data['today']) && abs($server->diffInDays($data['today'])) <= 1 ? $data['today'] : $server->format('Y-m-d');
        $name   = (string) $request->user()?->name;

        $stay = $this->rooms->charge($business, array_map('intval', $data['order_ids']), (int) $data['stay_id'],
            (float) $data['total'], $today, $name !== '' ? mb_substr($name, 0, 120) : null);

        // The till prints the slip that the guest signs from this
        return response()->json(['data' => ['room_name' => $stay->room_name, 'by' => $name !== '' ? $name : null]]);
    }
}
