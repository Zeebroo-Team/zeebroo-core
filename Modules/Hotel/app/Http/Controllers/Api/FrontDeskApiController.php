<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Modules\Business\Models\Business;
use Modules\Hotel\Http\Controllers\Api\Concerns\FormatsBookings;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Services\HotelFrontDeskService;
use Modules\Hotel\Services\HotelGuestPageService;
use Modules\Hotel\Services\HotelHousekeepingService;

/** Arrivals, guests in the hotel, check-in and check-out. */
class FrontDeskApiController extends HotelApiController
{
    use FormatsBookings;

    private const PERMISSION = 'hotel_front_desk';

    public function __construct(private readonly HotelFrontDeskService $desk) {}

    /** Guests to check in today, late ones included, and guests who are in the hotel. */
    public function index(Request $request, HotelGuestPageService $guestPage): JsonResponse
    {
        $business = $this->desk($request);
        $today = $this->today($request);
        $bookings = fn () => HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id);
        $format = fn (HotelBooking $b) => $this->format($b, $today);

        return response()->json(['data' => [
            'arrivals' => $bookings()->toCheckIn($today)->orderBy('guest_name')->get()->map($format),
            'in_house' => $bookings()->where('status', 'checked_in')->orderBy('check_out')->orderBy('guest_name')->get()->map($format),
            'guest_page' => $guestPage->isOn($business), // show the code of each room
        ]]);
    }

    /** Every room with its state, to choose from at check-in or for a room change. */
    public function rooms(Request $request, HotelHousekeepingService $housekeeping): JsonResponse
    {
        $business = $this->desk($request);
        $cleaning = $housekeeping->busyRooms($business->id, $this->today($request));
        $rooms = HotelRoom::with('activeStay', 'roomType')->where('business_id', $business->id)->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (HotelRoom $r) => [
                'id'           => (int) $r->id,
                'name'         => $r->name,
                'floor'        => $r->floor,
                'room_type_id' => $r->room_type_id,
                'type_name'    => $r->roomType?->name,
                'condition'    => $r->condition,
                'is_occupied'  => $r->activeStay !== null,
                'cleaning_by'  => $r->condition === 'dirty' ? ($cleaning[$r->id] ?? null) : null, // being cleaned now
            ]);

        return response()->json(['data' => $rooms->values()]);
    }

    public function checkIn(Request $request, int $booking): JsonResponse
    {
        $business = $this->desk($request);
        $rooms = $request->validate([
            'rooms'   => ['required', 'array', 'min:1'],
            'rooms.*' => ['required', 'integer', 'distinct'],
        ], ['rooms.required' => 'Choose a room for every booked room.'])['rooms'];

        return $this->answer($request, $this->desk->checkIn($business, $booking, $rooms, $this->today($request)));
    }

    public function undoCheckIn(Request $request, int $booking): JsonResponse
    {
        return $this->answer($request, $this->desk->undoCheckIn($this->desk($request), $booking, $this->today($request)));
    }

    public function checkOut(Request $request, int $booking): JsonResponse
    {
        $business = $this->desk($request);
        $data = $this->validatedSettlement($request) + $request->validate([
            'open_requests'   => ['nullable', 'array'], // the guest requests the user saw; an older app does not send them
            'open_requests.*' => ['integer'],
        ]);

        return $this->answer($request, $this->desk->checkOut($business, $booking, $data, $this->user($request, $business), $this->today($request)));
    }

    public function move(Request $request, int $stay): JsonResponse
    {
        $business = $this->desk($request);
        $data = $request->validate([
            'room_id' => ['required', 'integer'],
            'charge'  => ['nullable', 'boolean'], // the price of the new room from today on; an older app keeps the price
            'total'   => ['nullable', 'required_if_accepted:charge', 'numeric'], // what the user saw
        ]);
        $total = $request->boolean('charge') ? (float) $data['total'] : null;

        return $this->answer($request, $this->desk->move($business, $stay, (int) $data['room_id'], $this->today($request), $total, $this->by($request)));
    }

    /** The new total when the guest pays the price of the new room, before it is saved. */
    public function quoteMove(Request $request, int $stay): JsonResponse
    {
        $business = $this->desk($request);
        $room = (int) $request->validate(['room_id' => ['required', 'integer']])['room_id'];
        $new = $this->desk->quoteMove($business, $stay, $room, $this->today($request));

        return response()->json(['data' => ['total' => (float) $new['booking']->total, 'nights' => $new['nights']]]);
    }

    /** How many guests fit, and the new total for other guests, before it is saved. */
    public function quoteGuests(Request $request, int $booking): JsonResponse
    {
        $business = $this->desk($request);
        $data = $request->validate($this->guestCountRules());
        $model = HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)->findOrFail($booking);
        $new = $this->desk->quoteGuests($model, $this->guestCounts($data), $request->boolean('charge'), $this->today($request));

        return response()->json(['data' => [
            'total'  => (float) $new['booking']->total,
            'nights' => $new['nights'], // from today to departure
            'extra'  => $new['extra'], // per night for the added guests, when they are charged
            'lines'  => $new['limits'],
        ]]);
    }

    public function changeGuests(Request $request, int $booking): JsonResponse
    {
        $business = $this->desk($request);
        $data = $request->validate(['guests' => ['required', 'array']] + $this->guestCountRules() + ['total' => ['required', 'numeric']]);

        return $this->answer($request, $this->desk->changeGuests($business, $booking, $this->guestCounts($data), $request->boolean('charge'),
            (float) $data['total'], $this->today($request), $this->by($request)));
    }

    /** The new total for another departure date, before it is saved. */
    public function quoteDeparture(Request $request, int $booking): JsonResponse
    {
        $business = $this->desk($request);
        $date = $request->validate(['check_out' => ['required', 'date_format:Y-m-d']])['check_out'];
        $model = HotelBooking::with('lines', 'stays')->where('business_id', $business->id)->findOrFail($booking);

        return response()->json(['data' => ['total' => $this->desk->quoteDeparture($business, $model, $date, $this->today($request))]]);
    }

    public function changeDeparture(Request $request, int $booking): JsonResponse
    {
        $business = $this->desk($request);
        $data = $request->validate(['check_out' => ['required', 'date_format:Y-m-d'], 'total' => ['required', 'numeric']]);

        return $this->answer($request, $this->desk->changeDeparture($business, $booking, $data['check_out'], (float) $data['total'], $this->today($request)));
    }

    /** The new total with one more room, before it is saved. */
    public function quoteRoom(Request $request, int $booking): JsonResponse
    {
        $business = $this->desk($request);
        $data = $request->validate($this->addRoomRules());
        $model = HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)->findOrFail($booking);
        $new = $this->desk->quoteRoom($business, $model, (int) $data['room_id'], (int) $data['guests'], $request->boolean('charge'), $this->today($request));

        return response()->json(['data' => ['total' => (float) $new['booking']->total] + Arr::only($new, ['nights', 'extra', 'max'])]);
    }

    public function addRoom(Request $request, int $booking): JsonResponse
    {
        $business = $this->desk($request);
        $data = $request->validate($this->addRoomRules() + ['total' => ['required', 'numeric']]);

        return $this->answer($request, $this->desk->addRoom($business, $booking, (int) $data['room_id'], (int) $data['guests'], $request->boolean('charge'),
            (float) $data['total'], $this->today($request), $this->by($request)));
    }

    /** @return array<string, list<string>> */
    private function addRoomRules(): array
    {
        return ['room_id' => ['required', 'integer'], 'guests' => ['required', 'integer', 'min:1', 'max:100'], 'charge' => ['nullable', 'boolean']];
    }

    /** @return array<string, list<string>> */
    private function guestCountRules(): array
    {
        return ['guests' => ['nullable', 'array'], 'guests.*' => ['required', 'integer', 'min:1', 'max:10000'], 'charge' => ['nullable', 'boolean']];
    }

    /** @param array<string, mixed> $data @return array<int, int> number of guests per booking line id */
    private function guestCounts(array $data): array
    {
        return array_map(intval(...), $data['guests'] ?? []);
    }

    private function desk(Request $request): Business
    {
        return $this->business($request, self::PERMISSION);
    }

    private function answer(Request $request, HotelBooking $booking): JsonResponse
    {
        return response()->json(['data' => $this->format($booking, $this->today($request))]);
    }
}
