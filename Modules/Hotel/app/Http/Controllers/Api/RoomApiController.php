<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Services\HotelRoomService;

class RoomApiController extends HotelApiController
{
    public function __construct(private readonly HotelRoomService $rooms) {}

    /** Every room of the business. The desktop app searches and filters the list itself. */
    public function index(Request $request): JsonResponse
    {
        $rooms = HotelRoom::with('activeStay.booking.customer')->where('business_id', $this->business($request)->id)->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE) // 2 before 10
            ->map(fn (HotelRoom $r) => $this->format($r));

        return response()->json(['data' => $rooms->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $room = HotelRoom::create($this->validated($request, $business) + ['business_id' => $business->id]);

        return response()->json(['data' => $this->format($room)], 201);
    }

    public function update(Request $request, int $room): JsonResponse
    {
        $business = $this->business($request);
        $model = $this->findRoom($business, $room);
        $this->rooms->update($model, $this->validated($request, $business, $model));

        return response()->json(['data' => $this->format($model)]);
    }

    /** One-click change on a room card: clean, dirty or out of order. */
    public function status(Request $request, int $room): JsonResponse
    {
        $model = $this->findRoom($this->business($request, 'hotel_rooms', 'hotel_front_desk'), $room);
        $condition = $request->validate(['condition' => ['required', Rule::in(HotelRoom::CONDITIONS)]])['condition'];

        return response()->json(['data' => $this->format($this->rooms->setCondition($model, $condition, $this->today($request), $this->by($request)))]);
    }

    public function destroy(Request $request, int $room): JsonResponse
    {
        $this->rooms->delete($this->findRoom($this->business($request), $room));

        return response()->json(['success' => true]);
    }

    private function findRoom(Business $business, int $id): HotelRoom
    {
        return HotelRoom::where('business_id', $business->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Business $business, ?HotelRoom $room = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60',
                Rule::unique('hotel_rooms', 'name')->where('business_id', $business->id)->ignore($room?->id)],
            'room_type_id' => ['required', 'integer', Rule::exists('hotel_room_types', 'id')->where('business_id', $business->id)],
            'floor'        => ['nullable', 'string', 'max:30'],
            'notes'        => ['nullable', 'string', 'max:1000'],
        ], [
            'name.unique'         => 'You already have a room with this number or name.',
            'room_type_id.exists' => 'This room type was deleted. Choose another one.',
        ], [
            'name'         => 'room number or name',
            'room_type_id' => 'room type',
        ]);
    }

    /** @return array<string, mixed> */
    private function format(HotelRoom $r): array
    {
        $guest = $r->activeStay?->booking;

        return [
            'id'           => (int) $r->id,
            'name'         => $r->name,
            'room_type_id' => $r->room_type_id,
            'floor'        => $r->floor,
            'is_occupied'  => $guest !== null,
            'guest'        => $guest ? ['name' => $guest->customer?->name ?? $guest->guest_name, 'check_out' => $guest->check_out->format('Y-m-d')] : null,
            'condition'    => $r->condition,
            'notes'        => $r->notes,
        ];
    }
}
