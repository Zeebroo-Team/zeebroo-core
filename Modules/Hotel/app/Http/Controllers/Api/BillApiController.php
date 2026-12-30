<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Hotel\Http\Controllers\Api\Concerns\FormatsBookings;
use Modules\Hotel\Models\HotelBillEvent;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingCharge;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Services\HotelBillService;

/** The guest's bill: rooms, package, extra charges and discount. */
class BillApiController extends HotelApiController
{
    use FormatsBookings;

    public function __construct(private readonly HotelBillService $bills) {}

    public function show(Request $request, int $booking): JsonResponse
    {
        $business = $this->staff($request);

        return $this->answer($request, HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)->findOrFail($booking));
    }

    public function addCharge(Request $request, int $booking): JsonResponse
    {
        $business = $this->staff($request);
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:80'],
            'price'    => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999'],
            'stay_id'  => ['nullable', 'integer'],
        ]);

        return $this->answer($request, $this->bills->addCharge($business, $booking, $data, $this->today($request), $this->by($request)));
    }

    public function removeCharge(Request $request, int $booking, int $charge): JsonResponse
    {
        $business = $this->staff($request);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']])['reason'];

        return $this->answer($request, $this->bills->removeCharge($business, $booking, $charge, $reason, $this->by($request)));
    }

    public function setDiscount(Request $request, int $booking): JsonResponse
    {
        $business = $this->discounter($request);
        $data = $request->validate([
            'type'   => ['required', Rule::in(HotelBooking::DISCOUNT_TYPES)],
            'value'  => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999'],
            'reason' => ['required', 'string', 'max:200'],
        ], [], ['value' => 'discount']);

        return $this->answer($request, $this->bills->setDiscount($business, $booking, $data, $this->by($request)));
    }

    public function removeDiscount(Request $request, int $booking): JsonResponse
    {
        return $this->answer($request, $this->bills->removeDiscount($this->discounter($request), $booking, $this->by($request)));
    }

    private function staff(Request $request): Business
    {
        return $this->business($request, 'hotel_front_desk', 'hotel_bookings');
    }

    /** A discount needs its own permission on top of seeing the bill. */
    private function discounter(Request $request): Business
    {
        $this->staff($request);

        return $this->business($request, 'hotel_discount');
    }

    private function by(Request $request): ?string
    {
        $name = $request->user()?->name;

        return $name ? mb_substr($name, 0, 120) : null;
    }

    private function answer(Request $request, HotelBooking $booking): JsonResponse
    {
        return response()->json(['data' => [
            'booking' => $this->format($booking, $this->today($request)),
            'open'    => $booking->billIsOpen(),
            'charges' => $booking->charges->sortBy('id')->map(fn (HotelBookingCharge $c) => [
                'id'         => (int) $c->id,
                'name'       => $c->name,
                'price'      => (float) $c->price,
                'quantity'   => (float) $c->quantity,
                'total'      => (float) $c->total,
                'room_name'  => $c->room_name,
                'charged_on' => $c->charged_on->format('Y-m-d'),
            ])->values(),
            'history' => $booking->billEvents()->latest('id')->get()->map(fn (HotelBillEvent $e) => [
                'text'   => $e->text,
                'reason' => $e->reason,
                'by'     => $e->user_name,
                'at'     => $e->created_at?->toIso8601String(),
            ]),
            'items'   => HotelChargeItem::where('business_id', $booking->business_id)->orderBy('name')->get()
                ->map(fn (HotelChargeItem $i) => ['id' => (int) $i->id, 'name' => $i->name, 'price' => (float) $i->price]),
        ]]);
    }
}
