<?php

namespace Modules\Hotel\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelRoom;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;

class RoomApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    /** Every room of the business. The desktop app searches and filters the list itself. */
    public function index(Request $request): JsonResponse
    {
        $rooms = HotelRoom::where('business_id', $this->business($request)->id)->get()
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
        $model->update($this->validated($request, $business, $model));

        return response()->json(['data' => $this->format($model)]);
    }

    public function destroy(Request $request, int $room): JsonResponse
    {
        $this->findRoom($this->business($request), $room)->delete();

        return response()->json(['success' => true]);
    }

    private function business(Request $request): Business
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'hotel_rooms');

        return $business;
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
            'type'            => ['required', Rule::in(HotelRoom::TYPES)],
            'floor'           => ['nullable', 'string', 'max:30'],
            'max_guests'      => ['required', 'integer', 'min:1', 'max:100'],
            'price_per_night' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'status'          => ['required', Rule::in(HotelRoom::STATUSES)],
            'notes'           => ['nullable', 'string', 'max:1000'],
        ], [
            'name.unique' => 'You already have a room with this number or name.',
        ], [
            'name'            => 'room number or name',
            'max_guests'      => 'number of guests',
            'price_per_night' => 'price per night',
        ]);
    }

    /** @return array<string, mixed> */
    private function format(HotelRoom $r): array
    {
        return [
            'id'              => (int) $r->id,
            'name'            => $r->name,
            'type'            => $r->type,
            'floor'           => $r->floor,
            'max_guests'      => (int) $r->max_guests,
            'price_per_night' => (float) $r->price_per_night,
            'status'          => $r->status,
            'notes'           => $r->notes,
        ];
    }
}
