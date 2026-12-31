<?php

namespace Modules\Hotel\Http\Controllers\Api\Concerns;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelStay;
use Modules\Hotel\Services\HotelCurrencyService;
use Modules\Pos\Models\Customer;

/** Reservations and Front Desk send bookings in the same shape. */
trait FormatsBookings
{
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
                : ['customer_id' => null, 'name' => $b->guest_name, 'phone' => $b->guest_phone, 'email' => null, 'id_number' => null,
                    'nationality' => null, 'birth_date' => null, 'address' => null],
            'company'        => $b->company ? ['id' => (int) $b->company->id, 'name' => $b->company->name] : null,
            'source'         => $b->fromWebsite() ? ['key' => $b->source, 'name' => $b->sourceName(), 'ref' => $b->source_ref, 'price' => (float) $b->source_price,
                'paid' => (float) $b->source_paid, 'own_package_total' => (float) $b->own_package_total] : null, // null: booked directly
            'lines'          => $b->lines->map(fn (HotelBookingLine $l) => [
                'room_type_id' => $l->room_type_id,
                'type_name'    => $l->type_name,
                'rooms'        => $l->rooms,
                'guests'       => $l->guests,
                'total'        => (float) $l->total,
                'normal_total' => $l->normal_total === null ? null : (float) $l->normal_total, // without a company or special price
                'own_total'    => $l->own_total === null ? null : (float) $l->own_total, // without the price of a website
                'extra_per_night' => (float) $l->extra_per_night, // for extra guests, in the total already
                'extra_guests' => $l->extraGuests(), // null: not known
                'is_changed'   => $l->rest_per_night !== null, // changed during the stay, so not every night costs the same
            ])->values(),
            'stays'          => $b->stays->map(fn (HotelStay $s) => [
                'id'           => (int) $s->id,
                'room_id'      => $s->room_id,
                'room_name'    => $s->room_name,
                'room_type_id' => $s->room_type_id,
                'arrived_on'   => $s->arrived_on->format('Y-m-d'),
                'guest_code'   => $s->left_on ? null : $s->guest_code, // for the guest page (QR code in the room)
            ])->sortBy('room_name', SORT_NATURAL)->values(),
            'package_id'     => $b->package_id,
            'package_name'   => $b->package_name,
            'package_total'  => (float) $b->package_total,
            'package_per'    => $b->package_rest_per_night === null ? $b->package?->charge_per : null, // person | room; null: not every night costs the same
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
            'tours_total'    => $bill['tours'], // tours and taxis on the bill
            'rates'          => ['service_percent' => (float) $b->service_percent, 'tax_lines' => $b->tax_lines ?? []],
            'bill_total'     => $bill['total'],
            'bill_to'        => $b->bill_to, // guest | stay | all
            'company_total'  => $b->companyPart(),
            'website_total'  => $b->websitePart(), // paid to Booking.com or another website
            'guest_total'    => $b->guestPart(),
            'paid_total'     => $b->paid(),
            'foreign_paid'   => $b->foreignPaid(), // the part of it paid in USD or EUR
            'sale_number'    => $b->sale?->sale_number,
            'bill_reopened'  => $b->bill_reopened,
            'notes'          => $b->notes,
            'vehicle_number' => $b->vehicle_number,
        ];
    }

    /** @return array<string, mixed> */
    protected function formatGuest(Customer $c): array
    {
        return ['customer_id' => (int) $c->id, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'id_number' => $c->id_number,
            'nationality' => $c->nationality, 'birth_date' => $c->birth_date?->format('Y-m-d'), 'address' => $c->address];
    }

    /** Where the guest booked. @return array<string, list<mixed>> */
    protected function sourceRules(): array
    {
        return [
            'source'       => ['nullable', 'array'],
            'source.key'   => ['required_with:source', Rule::in(array_keys(HotelBooking::SOURCES))],
            'source.name'  => ['nullable', 'required_if:source.key,other', 'string', 'max:60'],
            'source.ref'   => ['nullable', 'string', 'max:60'],
            'source.price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'source.paid'  => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
        ];
    }

    private const SOURCE_MESSAGES = ['source.name.required_if' => 'Enter where the guest booked.'];

    private const SOURCE_NAMES = ['source.key' => 'booking source', 'source.name' => 'website name', 'source.ref' => 'website booking number',
        'source.price' => 'price on the website', 'source.paid' => 'amount paid on the website'];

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
            'company_total' => ['nullable', 'numeric'], // an older app does not know the company's part
            'website_total' => ['nullable', 'numeric'],
            'paid_total'  => ['required', 'numeric'],
            'paid_amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'paid_method' => ['nullable', Rule::requiredIf((float) $request->input('paid_amount') > 0), Rule::in(array_keys(HotelBooking::PAY_METHODS))],
            'paid_currency' => ['nullable', Rule::in(HotelCurrencyService::CODES)], // of paid_amount, or to give back in
            'rate'        => ['nullable', 'numeric'], // what the user saw
            'given'      => ['nullable', 'numeric', 'decimal:0,2', 'min:0'], // USD or EUR the guest hands over, when it is more
            'change'     => ['nullable', 'numeric', 'min:0'], // what the user saw
            'credit'      => ['nullable', 'boolean'], // leave the rest as customer credit
        ], [], ['paid_amount' => 'payment', 'paid_method' => 'payment method']);
    }
}
