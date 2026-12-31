<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Hotel\Services\HotelAlertService;

/** The red numbers on the hotel tabs. Staff only get the parts they may open. */
class AlertApiController extends HotelApiController
{
    private const PARTS = ['desk' => 'hotel_front_desk', 'bookings' => 'hotel_bookings', 'housekeeping' => 'hotel_housekeeping', 'requests' => 'hotel_front_desk'];

    public function __invoke(Request $request, HotelAlertService $alerts): JsonResponse
    {
        $business = $this->business($request, ...array_values(self::PARTS));
        $member = $this->resolveMember($request, $business); // null: the owner
        $allowed = array_filter(self::PARTS, fn (string $p) => $member === null || $member->hasPermission($p));
        $today = $this->today($request);

        return response()->json(['data' => array_map(fn (string $part) => $alerts->{$part}($business, $today), array_combine(array_keys($allowed), array_keys($allowed)))]);
    }
}
