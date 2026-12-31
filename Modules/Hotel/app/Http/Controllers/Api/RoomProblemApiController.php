<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomProblem;
use Modules\Hotel\Services\HotelRoomProblemService;

/** Hotel > Housekeeping > Problems. Every answer has all open problems and one page of the fixed ones. No guest names. */
class RoomProblemApiController extends HotelApiController
{
    public function __construct(private readonly HotelRoomProblemService $problems) {}

    public function index(Request $request): JsonResponse
    {
        return $this->answer($request, $this->cleaner($request));
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->cleaner($request);
        $data = $request->validate([
            'room_id'      => ['required', 'integer'],
            'note'         => ['required', 'string', 'max:500'],
            'out_of_order' => ['nullable', 'boolean'],
        ], [], ['note' => 'problem']);
        $this->problems->report($business, (int) $data['room_id'], $data['note'], (bool) ($data['out_of_order'] ?? false), $this->today($request), $this->by($request));

        return $this->answer($request, $business);
    }

    public function fix(Request $request, int $problem): JsonResponse
    {
        $business = $this->cleaner($request);
        $data = $request->validate([
            'condition' => ['nullable', Rule::in(HotelRoom::CONDITIONS)],
            'fix_note'  => ['nullable', 'string', 'max:500'],
        ]);
        $this->problems->fix($business, $problem, $data['condition'] ?? null, $data['fix_note'] ?? null, $this->today($request), $this->by($request));

        return $this->answer($request, $business);
    }

    public function reopen(Request $request, int $problem): JsonResponse
    {
        $business = $this->cleaner($request);
        $this->problems->reopen($business, $problem);

        return $this->answer($request, $business);
    }

    private function cleaner(Request $request): Business
    {
        return $this->business($request, 'hotel_housekeeping');
    }

    private function answer(Request $request, Business $business): JsonResponse
    {
        $fixed = $this->problems->fixed($business);
        $page = $this->perPage($request) ? $this->pageOf($fixed, $request) : null;
        $rooms = HotelRoom::with('activeStay')->where('business_id', $business->id)->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);

        return response()->json(['data' => [
            'open'  => $this->problems->open($business)->map($this->format(...))->values(),
            'fixed' => ($page?->getCollection() ?? $fixed->limit(HotelRoomProblemService::FIXED_SHOWN)->get())->map($this->format(...))->values(),
            'fixed_meta' => $page ? $this->pageMeta($page) : null,
            'rooms' => $rooms->map(fn (HotelRoom $r) => [
                'id'              => (int) $r->id,
                'name'            => $r->name,
                'floor'           => $r->floor,
                'is_occupied'     => $r->activeStay !== null,
                'is_out_of_order' => $r->condition === 'out_of_order',
            ])->values(),
        ]]);
    }

    /** @return array<string, mixed> */
    private function format(HotelRoomProblem $p): array
    {
        return [
            'id'              => (int) $p->id,
            'room_id'         => $p->room_id,
            'room_name'       => $p->room?->name ?? $p->room_name,
            'floor'           => $p->room?->floor,
            'is_out_of_order' => $p->room?->condition === 'out_of_order',
            'note'            => $p->note,
            'reported_by'     => $p->reported_by,
            'reported_at'     => $p->created_at?->toIso8601String(),
            'fixed_by'        => $p->fixed_by,
            'fixed_at'        => $p->fixed_at?->toIso8601String(),
            'fix_note'        => $p->fix_note,
        ];
    }
}
