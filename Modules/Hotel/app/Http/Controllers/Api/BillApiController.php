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
use Modules\Hotel\Models\HotelPayment;
use Modules\Hotel\Models\HotelTour;
use Modules\Hotel\Services\HotelBillService;
use Modules\Hotel\Services\HotelCurrencyService;
use Modules\Hotel\Services\HotelRestaurantService;
use Modules\Hotel\Services\HotelSettingsService;

/** The guest's bill: rooms, package, extra charges, discount and payments. */
class BillApiController extends HotelApiController
{
    use FormatsBookings;

    public function __construct(private readonly HotelBillService $bills, private readonly HotelSettingsService $settings, private readonly HotelRestaurantService $restaurant, private readonly HotelCurrencyService $currencies) {}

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
        $data = $request->validate(['reason' => ['required', 'string', 'max:200'], 'restock' => ['nullable', 'boolean']]);

        return $this->answer($request, $this->bills->removeCharge($business, $booking, $charge, $data['reason'], $this->by($request), (bool) ($data['restock'] ?? true)));
    }

    public function removeRestaurantBill(Request $request, int $booking, int $bill): JsonResponse
    {
        $business = $this->staff($request);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']])['reason'];

        return $this->answer($request, $this->bills->removeRestaurantBill($business, $booking, $bill, $reason, $this->by($request)));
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

    public function billTo(Request $request, int $booking): JsonResponse
    {
        $business = $this->staff($request);
        $billTo = $request->validate(['bill_to' => ['required', Rule::in(HotelBooking::BILL_TO)]])['bill_to'];

        return $this->answer($request, $this->bills->setBillTo($business, $booking, $billTo, $this->by($request)));
    }

    /** Changes the price of the stay, so the front desk alone cannot do it. */
    public function source(Request $request, int $booking): JsonResponse
    {
        $business = $this->business($request, 'hotel_bookings');
        $data = $request->validate($this->sourceRules(), self::SOURCE_MESSAGES, self::SOURCE_NAMES);

        return $this->answer($request, $this->bills->setSource($business, $booking, $data['source'] ?? null, $this->by($request)));
    }

    public function pay(Request $request, int $booking): JsonResponse
    {
        $business = $this->staff($request);

        return $this->answer($request, $this->bills->pay($business, $booking, $this->validatedPayment($request, 'nullable'), $this->user($request, $business)));
    }

    public function giveBack(Request $request, int $booking): JsonResponse
    {
        $business = $this->staff($request);

        return $this->answer($request, $this->bills->giveBack($business, $booking, $this->validatedPayment($request, 'required'), $this->user($request, $business)));
    }

    /** Needs its own permission: it takes a sale back. */
    public function reopen(Request $request, int $booking): JsonResponse
    {
        $this->staff($request);
        $business = $this->business($request, 'hotel_reopen_bill');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']])['reason'];

        return $this->answer($request, $this->bills->reopen($business, $booking, $reason, $this->user($request, $business), $this->by($request)));
    }

    public function close(Request $request, int $booking): JsonResponse
    {
        $business = $this->staff($request);

        return $this->answer($request, $this->bills->close($business, $booking, $this->validatedSettlement($request), $this->user($request, $business)));
    }

    /** @return array<string, mixed> */
    private function validatedPayment(Request $request, string $note): array
    {
        return $request->validate([
            'amount'     => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'method'     => ['required', Rule::in(array_keys(HotelBooking::PAY_METHODS))],
            'currency'   => ['nullable', Rule::in(HotelCurrencyService::CODES)], // of the amount; empty: own currency
            'rate'       => ['nullable', 'numeric'], // what the user saw
            'given'      => ['nullable', 'numeric', 'decimal:0,2', 'min:0'], // USD or EUR the guest hands over, when it is more
            'change'     => ['nullable', 'numeric', 'min:0'], // what the user saw
            'note'       => [$note, 'string', 'max:200'],
            'paid_total' => ['required', 'numeric'], // what the user saw
        ], ['note.required' => 'Enter a reason.'], ['method' => 'payment method']);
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

    private function answer(Request $request, HotelBooking $booking): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json(['data' => [
            'booking' => $this->format($booking, $this->today($request)) + [
                'currencies'      => (object) $this->currencies->rates($business), // to pay in, at today's rate
                'bill_currencies' => (object) $this->currencies->billRates($business, $booking), // to show the bill in
            ],
            'open'    => $booking->billIsOpen(),
            'charges' => $booking->charges->sortBy('id')->map(fn (HotelBookingCharge $c) => [
                'id'         => (int) $c->id,
                'name'       => $c->name,
                'price'      => (float) $c->price,
                'quantity'   => (float) $c->quantity,
                'total'      => (float) $c->total,
                'room_name'  => $c->room_name,
                'charged_on' => $c->charged_on->format('Y-m-d'),
                'from_stock' => $c->item_id !== null,
            ])->values(),
            'restaurant' => $this->restaurant->details($booking),
            // Without the commission: that is for the tour desk only
            'tours' => $booking->roomTours->sortBy('service_date')->map(fn (HotelTour $t) => [
                'name'         => $t->name,
                'price'        => (float) $t->price,
                'people'       => $t->people,
                'service_date' => $t->service_date->format('Y-m-d'),
                'service_time' => $t->service_time,
            ])->values(),
            'payments' => $booking->payments->sortBy('id')->map(fn (HotelPayment $p) => [
                'amount' => (float) $p->amount,
                'method' => $p->method,
                'foreign' => $p->currency ? ['currency' => $p->currency, 'amount' => (float) $p->foreign_amount, 'rate' => (float) $p->rate,
                    'given' => $p->change_amount > 0 ? (float) $p->foreign_given : null, 'change' => (float) $p->change_amount] : null,
                'note'   => $p->note,
                'by'     => $p->user_name,
                'at'     => $p->paid_at?->toIso8601String(),
            ])->values(),
            'history' => $booking->billEvents()->latest('id')->get()->map(fn (HotelBillEvent $e) => [
                'text'   => $e->text,
                'reason' => $e->reason,
                'by'     => $e->user_name,
                'at'     => $e->created_at?->toIso8601String(),
            ]),
            'printed' => $this->settings->printed($business), // extra lines on the printed bill
            'items'   => HotelChargeItem::where('business_id', $booking->business_id)->orderBy('name')->get()
                ->reject(fn (HotelChargeItem $i) => in_array($i->kind, ['free', 'lend'], true))->values() // nothing to charge
                ->map(fn (HotelChargeItem $i) => ['id' => (int) $i->id, 'name' => $i->name, 'price' => (float) $i->price, 'stock' => $i->inStock()]),
        ]]);
    }
}
