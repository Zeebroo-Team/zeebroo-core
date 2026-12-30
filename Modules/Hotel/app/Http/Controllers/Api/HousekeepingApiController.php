<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Hotel\Services\HotelHousekeepingService;

/** Hotel > Housekeeping: the rooms to clean today. Every answer is the whole list, so all devices agree. */
class HousekeepingApiController extends HotelApiController
{
    public function __construct(private readonly HotelHousekeepingService $housekeeping) {}

    public function index(Request $request): JsonResponse
    {
        return $this->answer($request, $this->cleaner($request));
    }

    public function assign(Request $request): JsonResponse
    {
        $business = $this->cleaner($request);
        $data = $request->validate([
            'rooms'   => ['required', 'array', 'min:1', 'max:500'],
            'rooms.*' => ['required', 'integer', 'distinct'],
            'staff'   => ['nullable', 'string', 'max:120'],
        ]);
        $this->housekeeping->assign($business, $data['rooms'], $data['staff'] ?? null, $this->today($request));

        return $this->answer($request, $business);
    }

    public function start(Request $request, int $room): JsonResponse
    {
        $business = $this->cleaner($request);
        $this->housekeeping->start($business, $room, $this->today($request), $this->by($request));

        return $this->answer($request, $business);
    }

    public function finish(Request $request, int $room): JsonResponse
    {
        $business = $this->cleaner($request);
        $this->housekeeping->finish($business, $room, $this->today($request), $this->by($request));

        return $this->answer($request, $business);
    }

    public function undo(Request $request, int $room): JsonResponse
    {
        $business = $this->cleaner($request);
        $this->housekeeping->undo($business, $room, $this->today($request));

        return $this->answer($request, $business);
    }

    /** Daily cleaning on or off, for the person who manages the rooms. */
    public function settings(Request $request): JsonResponse
    {
        $business = $this->business($request, 'hotel_rooms');
        $this->housekeeping->setDaily($business, (bool) $request->validate(['daily' => ['required', 'boolean']])['daily']);

        return $this->answer($request, $business);
    }

    private function cleaner(Request $request): Business
    {
        return $this->business($request, 'hotel_housekeeping');
    }

    private function answer(Request $request, Business $business): JsonResponse
    {
        return response()->json(['data' => [
            'rooms' => $this->housekeeping->rooms($business, $this->today($request)),
            'staff' => $this->housekeeping->staff($business),
            'me'    => $this->by($request),
            'daily' => $this->housekeeping->dailyIsOn($business),
        ]]);
    }
}
