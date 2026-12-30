<?php

namespace Modules\Hotel\Http\Controllers\Api\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelStay;
use Modules\Pos\Models\Customer;

/** Reservations and Front Desk send bookings in the same shape. */
trait FormatsBookings
{
    /** The hotel's own date, sent by the app: the server runs on UTC, so the two can be a day apart. */
    protected function today(Request $request): string
    {
        $server = CarbonImmutable::today();
        $sent = (string) $request->input('today');

        return in_array($sent, [$server->subDay()->format('Y-m-d'), $server->addDay()->format('Y-m-d')], true) ? $sent : $server->format('Y-m-d');
    }

    /** @return array<string, mixed> */
    protected function format(HotelBooking $b, string $today): array
    {
        $bill = $b->bill();

        return [
            'id'             => (int) $b->id,
            'reference'      => HotelBooking::reference($b->number),
            'status'         => $b->status,
            'check_in'       => $b->check_in->format('Y-m-d'),
            'check_out'      => $b->check_out->format('Y-m-d'),
            'until'          => $b->until($today), // when the rooms are really free
            'guest'          => $b->customer ? $this->formatGuest($b->customer)
                : ['customer_id' => null, 'name' => $b->guest_name, 'phone' => $b->guest_phone, 'email' => null, 'id_number' => null],
            'lines'          => $b->lines->map(fn (HotelBookingLine $l) => [
                'room_type_id' => $l->room_type_id,
                'type_name'    => $l->type_name,
                'rooms'        => $l->rooms,
                'guests'       => $l->guests,
                'total'        => (float) $l->total,
            ])->values(),
            'stays'          => $b->stays->map(fn (HotelStay $s) => [
                'id'           => (int) $s->id,
                'room_id'      => $s->room_id,
                'room_name'    => $s->room_name,
                'room_type_id' => $s->room_type_id,
                'arrived_on'   => $s->arrived_on->format('Y-m-d'),
            ])->sortBy('room_name', SORT_NATURAL)->values(),
            'package_id'     => $b->package_id,
            'package_name'   => $b->package_name,
            'package_total'  => (float) $b->package_total,
            'total'          => (float) $b->total, // rooms and package
            'charges_total'  => $bill['charges'],
            'discount'       => $b->discount_type ? [
                'type'   => $b->discount_type,
                'value'  => (float) $b->discount_value,
                'amount' => $bill['discount'],
                'reason' => $b->discount_reason,
                'by'     => $b->discount_by,
            ] : null,
            'add_ons'        => $bill['add_ons'], // service charge and taxes
            'restaurant_total' => $bill['restaurant'], // restaurant orders charged to the room
            'rates'          => ['service_percent' => (float) $b->service_percent, 'tax_lines' => $b->tax_lines ?? []],
            'bill_total'     => $bill['total'],
            'paid_total'     => $b->paid(),
            'sale_number'    => $b->sale?->sale_number,
            'bill_reopened'  => $b->bill_reopened,
            'notes'          => $b->notes,
        ];
    }

    /** @return array<string, mixed> */
    protected function formatGuest(Customer $c): array
    {
        return ['customer_id' => (int) $c->id, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'id_number' => $c->id_number];
    }

    /**
     * What check-out and closing a reopened bill send: the total and paid amount the user saw,
     * and the last payment.
     *
     * @return array<string, mixed>
     */
    protected function validatedSettlement(Request $request): array
    {
        return $request->validate([
            'total'       => ['required', 'numeric'],
            'paid_total'  => ['required', 'numeric'],
            'paid_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'paid_method' => ['nullable', Rule::requiredIf((float) $request->input('paid_amount') > 0), Rule::in(array_keys(HotelBooking::PAY_METHODS))],
            'credit'      => ['nullable', 'boolean'], // leave the rest as customer credit
        ], [], ['paid_amount' => 'payment', 'paid_method' => 'payment method']);
    }
}
