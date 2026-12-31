<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Hotel\Services\HotelOverviewService;

/** The Overview tab: the hotel right now. Staff only get the parts they may open. */
class OverviewApiController extends HotelApiController
{
    private const PERMISSIONS = ['hotel_front_desk', 'hotel_bookings', 'hotel_housekeeping', 'hotel_rooms'];

    public function __invoke(Request $request, HotelOverviewService $overview): JsonResponse
    {
        $business = $this->business($request, ...self::PERMISSIONS);
        $member = $this->resolveMember($request, $business); // null: the owner
        $can = fn (string ...$any) => $member === null || array_filter($any, fn (string $p) => $member->hasPermission($p)) !== [];
        $today = $this->today($request);

        return response()->json(['data' => $overview->numbers($business)
            + ($can('hotel_front_desk', 'hotel_bookings') ? ['moves' => $overview->moves($business, $today)] : [])
            + ($can('hotel_housekeeping') ? ['housekeeping' => $overview->housekeeping($business, $today)] : [])
            + ($can('hotel_front_desk') ? ['desk' => $overview->desk($business, $today)] : [])]);
    }
}
