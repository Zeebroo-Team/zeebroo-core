<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Http\Controllers\Api\Concerns\FormatsBookings;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Services\HotelFrontDeskService;

/** Arrivals, guests in the hotel, check-in and check-out. */
class FrontDeskApiController extends HotelApiController
{
    use FormatsBookings;

    private const PERMISSION = 'hotel_front_desk';

    public function __construct(private readonly HotelFrontDeskService $desk) {}

    /** Guests to check in today, late ones included, and guests who are in the hotel. */
    public function index(Request $request): JsonResponse
    {
        $business = $this->desk($request);
        $today = $this->today($request);
        $bookings = fn () => HotelBooking::with('lines', 'customer', 'stays')->where('business_id', $business->id);
        $format = fn (HotelBooking $b) => $this->format($b, $today);

        return response()->json(['data' => [
            'arrivals' => $bookings()->where('status', 'confirmed')->whereDate('check_in', '<=', $today)->whereDate('check_out', '>', $today)
                ->orderBy('guest_name')->get()->map($format),
            'in_house' => $bookings()->where('status', 'checked_in')->orderBy('check_out')->orderBy('guest_name')->get()->map($format),
        ]]);
    }

    /** Every room with its state, to choose from at check-in or for a room change. */
    public function rooms(Request $request): JsonResponse
    {
        $rooms = HotelRoom::with('activeStay', 'roomType')->where('business_id', $this->desk($request)->id)->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (HotelRoom $r) => [
                'id'           => (int) $r->id,
                'name'         => $r->name,
                'floor'        => $r->floor,
                'room_type_id' => $r->room_type_id,
                'type_name'    => $r->roomType?->name,
                'condition'    => $r->condition,
                'is_occupied'  => $r->activeStay !== null,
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
        $data = $request->validate([
            'total'       => ['required', 'numeric'], // what the user saw
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_method' => ['nullable', Rule::requiredIf((float) $request->input('paid_amount') > 0), Rule::in(HotelBooking::PAY_METHODS)],
        ], [], ['paid_amount' => 'payment', 'paid_method' => 'payment method']);

        return $this->answer($request, $this->desk->checkOut($business, $booking, $data, $this->today($request)));
    }

    public function move(Request $request, int $stay): JsonResponse
    {
        $business = $this->desk($request);
        $room = (int) $request->validate(['room_id' => ['required', 'integer']])['room_id'];

        return $this->answer($request, $this->desk->move($business, $stay, $room, $this->today($request)));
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

    private function desk(Request $request): Business
    {
        return $this->business($request, self::PERMISSION);
    }

    private function answer(Request $request, HotelBooking $booking): JsonResponse
    {
        return response()->json(['data' => $this->format($booking, $this->today($request))]);
    }
}
