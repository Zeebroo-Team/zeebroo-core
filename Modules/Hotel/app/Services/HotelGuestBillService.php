<?php

namespace Modules\Hotel\Services;

use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingCharge;
use Modules\Hotel\Models\HotelPayment;
use Modules\Hotel\Models\HotelTour;

/**
 * The bill as the guest sees it on the guest page, only to look at. The same numbers as the printed bill, but
 * without the guest's name, and without the price that a company or travel agent pays: that is not for the guest.
 */
class HotelGuestBillService
{
    public function __construct(private readonly HotelBillPdfService $pdf, private readonly HotelRestaurantService $restaurant) {}

    /** @return array{rooms: ?string, lines: list<array<string, ?string>>, sums: list<array<string, mixed>>, due: array{name: string, amount: string}} */
    public function make(Business $business, HotelBooking $booking): array
    {
        $booking->loadMissing(HotelBooking::PARTS);
        $money = fn (float $v) => $this->pdf->money($business, $v);
        $signed = fn (float $v) => ($v < 0 ? '- ' : '').$money(abs($v));
        $company = $booking->company_id ? $booking->bill_to : 'guest';
        $rooms = $booking->stays->pluck('room_name')->unique()->sort(SORT_NATURAL)->values();
        $bill = $booking->bill();
        $part = $booking->guestPart();
        $due = round($part - $booking->paid(), 2);

        $sums = [];
        $sum = function (string $name, float $amount, bool $strong = false) use (&$sums, $signed): void {
            $sums[] = ['name' => $name, 'amount' => $signed($amount), 'strong' => $strong];
        };
        if ($company === 'stay') {
            // What is left of the discount, service charge and tax after the part of the company
            $rest = round($part - $bill['charges'] - $bill['restaurant'] - $bill['tours'], 2);
            if (abs($rest) >= 0.01) {
                $sum($bill['discount'] > 0 ? 'Service charge, tax and discount' : 'Service charge and tax', $rest);
            }
            $sum('Your part', $part, true);
        } elseif ($company === 'guest') {
            if ($bill['discount'] > 0) {
                $sum('Discount', -$bill['discount']);
            }
            foreach ($bill['add_ons'] as $a) {
                $sum($a['name'], $a['amount']);
            }
            $sum('Total', $bill['total'], true);
            if ($booking->websitePart() > 0) {
                $sum('Paid to '.$booking->sourceName(), -$booking->websitePart());
            }
        }
        foreach ($booking->payments->sortBy('id') as $p) {
            /** @var HotelPayment $p */
            $sums[] = ['name' => ($p->amount < 0 ? 'Given back' : 'Paid').', '.(HotelBooking::PAY_METHODS[$p->method] ?? 'Other').($p->paid_at ? ', '.$p->paid_at->format('j M') : ''),
                'amount' => $signed(-(float) $p->amount), 'strong' => false];
        }

        return [
            'rooms' => $rooms->count() > 1 ? 'One bill for rooms '.$rooms->join(', ', ' and ') : null,
            'lines' => $this->lines($booking, $company, $money),
            'sums'  => $sums,
            'due'   => ['name' => $due < 0 ? 'You get back' : 'To pay', 'amount' => $money(abs($due))],
        ];
    }

    /** @return list<array{name: string, text: ?string, amount: ?string}> amount null: the company pays it */
    private function lines(HotelBooking $booking, string $company, \Closure $money): array
    {
        $price = fn (float $v) => $company === 'all' ? null : $money($v);
        $text = fn (?string ...$parts) => implode(' - ', array_filter($parts)) ?: null;
        $manyRooms = $booking->stays->pluck('room_name')->unique()->count() > 1;
        $room = fn (?string $name) => $manyRooms && $name ? "Room $name" : null;

        $lines = $company === 'guest'
            ? array_map(fn (array $i) => ['name' => $i['name'], 'text' => $i['how'] ?: null, 'amount' => $money($i['total'])], $booking->stayItems($money))
            : [['name' => $booking->package_name ? 'Rooms and package' : 'Rooms', 'text' => null, 'amount' => null]];
        foreach ($booking->charges->sortBy('id') as $c) {
            /** @var HotelBookingCharge $c */
            $lines[] = ['name' => $c->name.((float) $c->quantity !== 1.0 ? ' x '.round((float) $c->quantity, 2) : ''), 'text' => $text($c->charged_on->format('j M'), $room($c->room_name)), 'amount' => $price((float) $c->total)];
        }
        foreach ($this->restaurant->details($booking) as $o) {
            $dishes = collect($o['dishes'])->map(fn (array $d) => "{$d['quantity']} x {$d['name']}")->join(', ');
            $lines[] = ['name' => $o['name'], 'text' => $text($dishes, $room($o['room_name'])), 'amount' => $price($o['amount'])];
        }
        foreach ($booking->roomTours->sortBy('service_date') as $t) {
            /** @var HotelTour $t */
            $lines[] = ['name' => $t->name, 'text' => $t->service_date->format('j M'), 'amount' => $price((float) $t->price)];
        }

        return $lines;
    }
}
