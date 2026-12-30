<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelCleaning;
use Modules\Hotel\Services\HotelCleaningHistoryService;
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

    /** Who cleaned what, for the person who manages the rooms: cleaners do not see each other's totals. */
    public function history(Request $request, HotelCleaningHistoryService $history): JsonResponse
    {
        $business = $this->business($request, 'hotel_rooms');
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to'   => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q'    => ['nullable', 'string', 'max:100'],
        ]);
        if (strtotime($data['to']) - strtotime($data['from']) > 366 * 86400) {
            throw ValidationException::withMessages(['from' => 'Choose a year or less.']);
        }
        $args = [$business, $data['from'], $data['to'], $data['q'] ?? ''];
        $page = $history->page(...$args);

        return response()->json([
            'data' => $page->getCollection()->map(fn (HotelCleaning $c) => [
                'id'         => (int) $c->id,
                'day'        => $c->day->format('Y-m-d'),
                'room_name'  => $c->room_name,
                'kind'       => $c->kind,
                'staff'      => $c->staff_name,
                'started_at' => $c->started_at?->toIso8601String(),
                'done_at'    => $c->done_at->toIso8601String(),
                'minutes'    => $history->minutes($c),
                'done_by'    => $c->done_by,
            ])->values(),
            'meta' => [
                'total'        => $page->total(),
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'cleaners'     => $history->byCleaner(...$args),
            ],
        ]);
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
            'open_problems' => $this->housekeeping->openProblems($business),
        ]]);
    }
}
