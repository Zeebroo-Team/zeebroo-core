<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBillEvent;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelPayment;
use Modules\Hotel\Services\Concerns\BuildsHotelReports;
use Modules\Pos\Models\Sale;

/**
 * The hotel reports that list what happened: payments, bookings and discounts. Each counts on
 * the day it happened, in the hotel's own timezone. HotelReportService adds the title and views.
 */
class HotelActivityReportService
{
    use BuildsHotelReports;

    private const STATES = ['confirmed' => 'Confirmed', 'checked_in' => 'In the hotel', 'checked_out' => 'Checked out', 'cancelled' => 'Cancelled', 'no_show' => 'No-show'];

    // ── Payments ────────────────────────────────────────────────────────────

    public function payments(Business $business, string $from, string $to, string $view, string $today, string $tz): array
    {
        $payments = HotelPayment::query()->whereBetween('paid_at', $this->times($from, $to, $tz))
            ->whereIn('booking_id', HotelBooking::where('business_id', $business->id)->select('id'))
            ->orderBy('paid_at')->orderBy('id')->get()
            ->map(fn (HotelPayment $p) => [
                'at' => $this->local($p->paid_at, $tz), 'booking_id' => $p->booking_id, 'amount' => (float) $p->amount,
                'method' => isset(HotelBooking::PAY_METHODS[$p->method]) ? $p->method : 'other', 'note' => $p->note, 'by' => $p->user_name, 'foreign' => $p->foreignText(),
            ]);
        $owed = $this->owed($business);
        $sum = $this->money($payments);

        $body = match ($view) {
            'method' => $this->paymentsByMethod($payments),
            'day'    => $this->paymentsByDay($payments, $from, $to),
            'list'   => $this->paymentList($payments),
            'owed'   => $this->owedList($owed, $today),
        };

        return $body + [
            'description' => 'Money counts on the day it was taken, advances too. Credit paid later in Customers and payments of company invoices are not in this report, and neither is money that guests paid to a booking website.',
            'tiles'       => [
                $this->tile('Money received', $sum['net'], 'money', 'taken, less given back'),
                $this->tile('Taken', $sum['taken'], 'money'),
                $this->tile('Given back', $sum['given_back'], 'money'),
                $this->tile('Still to collect', round(array_sum(array_column($owed, 'left')), 2), 'money', $owed === [] ? 'every bill is paid' : 'now, from '.count($owed).(count($owed) === 1 ? ' bill' : ' bills')),
            ],
            'chart'       => null,
        ];
    }

    private function paymentsByMethod(Collection $payments): array
    {
        $rows = [];
        foreach (HotelBooking::PAY_METHODS as $key => $label) {
            $own = $payments->where('method', $key);
            if ($own->isNotEmpty()) {
                $rows[] = ['name' => $label, 'count' => $own->count()] + $this->money($own);
            }
        }

        return [
            'columns' => [$this->col('name', 'Method'), $this->col('count', 'Payments', 'int'), $this->col('taken', 'Taken', 'money'), $this->col('given_back', 'Given back', 'money'), $this->col('net', 'Received', 'money')],
            'rows'    => $rows,
            'totals'  => ['count' => $payments->count()] + $this->money($payments),
            'chart'   => $this->chart('group', 'Money taken', $rows, 'taken', 'money'),
        ];
    }

    private function paymentsByDay(Collection $payments, string $from, string $to): array
    {
        $methods = array_keys(HotelBooking::PAY_METHODS);
        $split = fn (Collection $own) => array_combine($methods, array_map(fn (string $m) => $this->money($own->where('method', $m))['taken'], $methods)) + $this->money($own);
        $byDay = $payments->groupBy(fn (array $p) => $p['at']->format('Y-m-d'));
        $rows = array_map(fn (string $day) => ['name' => $day] + $split($byDay->get($day, collect())), $this->days($from, $to));

        return [
            'columns' => [$this->nameCol('day'), ...array_map(fn (string $m) => $this->col($m, HotelBooking::PAY_METHODS[$m], 'money'), $methods), $this->col('given_back', 'Given back', 'money'), $this->col('net', 'Received', 'money')],
            'rows'    => $rows,
            'totals'  => $split($payments),
            'chart'   => $this->chart('time', 'Money taken', $rows, 'taken', 'money', 'day'),
        ];
    }

    private function paymentList(Collection $payments): array
    {
        $bookings = HotelBooking::with('customer')->findMany($payments->pluck('booking_id')->unique())->keyBy('id');
        $foreign = $payments->contains(fn (array $p) => $p['foreign'] !== ''); // USD or EUR

        return [
            'columns' => [$this->col('at', 'Time', 'datetime'), $this->col('booking', 'Booking'), $this->col('guest', 'Guest'), $this->col('method', 'Method'),
                ...($foreign ? [$this->col('foreign', 'Paid in')] : []), $this->col('note', 'Note'), $this->col('by', 'Taken by'), $this->col('amount', 'Amount', 'money')],
            'rows'    => $payments->map(fn (array $p) => ['at' => $p['at']->format('Y-m-d H:i:s'), 'method' => HotelBooking::PAY_METHODS[$p['method']]]
                + $this->who($bookings[$p['booking_id']]) + $p)->map(fn (array $r) => array_diff_key($r, ['booking_id' => 0] + ($foreign ? [] : ['foreign' => 0])))->all(),
            'totals'  => ['amount' => $this->money($payments)['net']],
        ];
    }

    private function owedList(array $owed, string $today): array
    {
        return [
            'description' => 'What guests and companies have to pay now, whatever dates you pick. For a guest in the hotel it is the bill of the whole stay.',
            'filter_line' => 'Now, '.$this->period($today, $today),
            'columns'     => [$this->col('booking', 'Booking'), $this->col('guest', 'Guest'), $this->col('phone', 'Phone'), $this->col('state', 'Bill'),
                $this->col('departure', 'Departure', 'date'), $this->col('total', 'Bill total', 'money'), $this->col('paid', 'Paid', 'money'), $this->col('left', 'Still to pay', 'money')],
            'rows'        => $owed,
            'totals'      => array_map(fn (float $v) => round($v, 2), array_combine($k = ['total', 'paid', 'left'], array_map(fn (string $c) => (float) array_sum(array_column($owed, $c)), $k))),
        ];
    }

    /**
     * Open bills that are not paid yet, and bills left as customer credit, the biggest first.
     *
     * @return list<array<string, mixed>>
     */
    public function owed(Business $business): array
    {
        return HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)
            ->where(fn (Builder $q) => $q->where('status', 'checked_in')->orWhere('bill_reopened', true)
                ->orWhere(fn (Builder $c) => $c->where('status', 'checked_out')->whereHas('sale', fn (Builder $s) => $s->where('payment_method', Sale::PAYMENT_CREDIT))))
            ->get()
            ->map(function (HotelBooking $b): array {
                $total = $b->bill()['total'];
                $left = $b->billIsOpen() ? round($total - $b->websitePart() - $b->paid(), 2) : $b->sale->creditDue();

                return $this->who($b) + [
                    'phone'     => $b->customer?->phone ?? $b->guest_phone,
                    'state'     => $b->status === 'checked_in' ? 'In the hotel' : ($b->bill_reopened ? 'Opened again' : ($b->companyPart() > 0 ? 'Company credit' : 'Customer credit')),
                    'departure' => $b->check_out->format('Y-m-d'),
                    'total'     => $total,
                    'paid'      => round($total - $left, 2),
                    'left'      => $left,
                ];
            })
            ->filter(fn (array $r) => $r['left'] > 0)->sortByDesc('left')->values()->all();
    }

    /** @return array{taken: float, given_back: float, net: float} */
    private function money(Collection $payments): array
    {
        $amounts = $payments->pluck('amount');

        return ['taken' => round($amounts->filter(fn (float $a) => $a > 0)->sum(), 2), 'given_back' => round($amounts->filter(fn (float $a) => $a < 0)->sum(), 2), 'net' => round($amounts->sum(), 2)];
    }

    // ── Bookings ────────────────────────────────────────────────────────────

    public function bookings(Business $business, string $from, string $to, string $view, string $tz): array
    {
        $own = fn () => HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id);
        $times = $this->times($from, $to, $tz);
        $new = $own()->whereBetween('created_at', $times)->orderBy('created_at')->orderBy('id')->get();
        // A closed booking cannot be changed, so its last change is when it was closed
        $closed = $own()->whereIn('status', ['cancelled', 'no_show'])->whereBetween('updated_at', $times)->orderBy('updated_at')->orderBy('id')->get();
        $count = fn (Collection $n, Collection $c) => ['new' => $n->count(), 'cancelled' => $c->where('status', 'cancelled')->count(),
            'no_show' => $c->where('status', 'no_show')->count(), 'kept' => round($c->sum(fn (HotelBooking $b) => $this->kept($b)), 2)];
        $sum = $count($new, $closed);

        $body = match ($view) {
            'new'    => $this->newList($new, $tz),
            'closed' => $this->closedList($closed, $sum['kept'], $tz),
            default  => $this->bookingCounts($new, $closed, $count, $from, $to, $view, $tz) + ['totals' => $sum],
        };

        return $body + [
            'description' => 'New bookings count on the day they were made, walk-in guests too. Cancelled bookings and no-shows count on the day they were marked. A restored booking is not counted as cancelled.',
            'tiles'       => [
                $this->tile('New bookings', $sum['new'], 'int'),
                $this->tile('Cancelled', $sum['cancelled'], 'int'),
                $this->tile('No-shows', $sum['no_show'], 'int'),
                $this->tile('Money kept', $sum['kept'], 'money', 'from cancelled bookings and no-shows'),
            ],
            'chart'       => null,
        ];
    }

    private function bookingCounts(Collection $new, Collection $closed, \Closure $count, string $from, string $to, string $by, string $tz): array
    {
        $group = fn (string $day) => $by === 'month' ? substr($day, 0, 7) : $day;
        $newBy = $new->groupBy(fn (HotelBooking $b) => $group($this->local($b->created_at, $tz)->format('Y-m-d')));
        $closedBy = $closed->groupBy(fn (HotelBooking $b) => $group($this->local($b->updated_at, $tz)->format('Y-m-d')));
        $rows = array_map(fn (string $g) => ['name' => $g] + $count($newBy->get($g, collect()), $closedBy->get($g, collect())),
            array_values(array_unique(array_map($group, $this->days($from, $to)))));

        return [
            'columns' => [$this->nameCol($by), $this->col('new', 'New bookings', 'int'), $this->col('cancelled', 'Cancelled', 'int'), $this->col('no_show', 'No-shows', 'int'), $this->col('kept', 'Money kept', 'money')],
            'rows'    => $rows,
            'chart'   => $this->chart('time', 'New bookings', $rows, 'new', 'int', $by),
        ];
    }

    private function newList(Collection $new, string $tz): array
    {
        $rows = $new->map(fn (HotelBooking $b) => ['at' => $this->local($b->created_at, $tz)->format('Y-m-d H:i:s')] + $this->stay($b))->all();

        return [
            'columns' => [$this->col('at', 'Booked', 'datetime'), ...$this->stayCols(), $this->col('price', 'Price', 'money')],
            'rows'    => $rows,
            'totals'  => ['price' => round(array_sum(array_column($rows, 'price')), 2)],
        ];
    }

    private function closedList(Collection $closed, float $kept, string $tz): array
    {
        $rows = $closed->map(fn (HotelBooking $b) => ['at' => $this->local($b->updated_at, $tz)->format('Y-m-d H:i:s')] + $this->stay($b) + ['kept' => $this->kept($b)])->all();

        return [
            'columns' => [$this->col('at', 'Marked', 'datetime'), ...$this->stayCols(), $this->col('price', 'Price', 'money'), $this->col('kept', 'Money kept', 'money')],
            'rows'    => $rows,
            'totals'  => ['price' => round(array_sum(array_column($rows, 'price')), 2), 'kept' => $kept],
        ];
    }

    private function stayCols(): array
    {
        return [$this->col('booking', 'Booking'), $this->col('guest', 'Guest'), $this->col('arrival', 'Arrival', 'date'), $this->col('departure', 'Departure', 'date'),
            $this->col('rooms', 'Rooms'), $this->col('state', 'Status')];
    }

    private function stay(HotelBooking $b): array
    {
        return $this->who($b) + [
            'arrival'   => $b->check_in->format('Y-m-d'),
            'departure' => $b->check_out->format('Y-m-d'),
            'rooms'     => $b->lines->map(fn ($l) => ($l->rooms > 1 ? $l->rooms.' x ' : '').$l->type_name)->implode(', '),
            'state'     => self::STATES[$b->status] ?? $b->status,
            'price'     => $b->bill()['total'],
        ];
    }

    /** A closed booking has a sale only when the hotel kept the advance, or a website still pays. */
    private function kept(HotelBooking $b): float
    {
        return $b->pos_sale_id ? round($b->paid() + $b->websitePart(), 2) : 0.0;
    }

    // ── Discounts ───────────────────────────────────────────────────────────

    public function discounts(Business $business, string $from, string $to, string $tz): array
    {
        [$start, $end] = $this->times($from, $to, $tz);
        // The day of the discount is in the bill history (HotelBillService::setDiscount). The last one counts
        $given = HotelBillEvent::query()->where('text', 'like', 'Discount: %')
            ->whereIn('booking_id', HotelBooking::where('business_id', $business->id)->whereNotNull('discount_type')->whereNotIn('status', ['cancelled', 'no_show'])->select('id'))
            ->selectRaw('booking_id, max(created_at) as given_at')->groupBy('booking_id')
            ->havingRaw('max(created_at) between ? and ?', [$start, $end])->orderBy('given_at')->pluck('given_at', 'booking_id');
        $bookings = HotelBooking::with(HotelBooking::PARTS)->findMany($given->keys())->keyBy('id');

        $rows = $given->map(function (string $at, int $id) use ($bookings, $tz): array {
            $b = $bookings[$id];
            $bill = $b->bill();

            return ['at' => $this->local($at, $tz)->format('Y-m-d H:i:s')] + $this->who($b) + [
                'bill'    => $bill['subtotal'],
                'percent' => $this->pct($bill['discount'], $bill['subtotal']),
                'amount'  => $bill['discount'],
                'reason'  => $b->discount_reason,
                'by'      => $b->discount_by,
            ];
        })->values();
        $total = round($rows->sum('amount'), 2);
        $bills = round($rows->sum('bill'), 2);
        $biggest = $rows->sortByDesc('amount')->first();
        $staff = $rows->groupBy(fn (array $r) => $r['by'] ?: 'Not known')->map(fn (Collection $own, string $name) => ['name' => $name, 'amount' => round($own->sum('amount'), 2)])->values()->all();

        return [
            'description' => 'Discounts on hotel bills, on the day they were given. The bill is before the discount, without restaurant orders, service charge and tax. Discounts given in the restaurant are in the restaurant reports.',
            'columns'     => [$this->col('at', 'Given', 'datetime'), $this->col('booking', 'Booking'), $this->col('guest', 'Guest'), $this->col('reason', 'Reason'), $this->col('by', 'Given by'),
                $this->col('bill', 'Bill', 'money'), $this->col('percent', '% off', 'pct'), $this->col('amount', 'Discount', 'money')],
            'rows'        => $rows->all(),
            'totals'      => ['bill' => $bills, 'percent' => $this->pct($total, $bills), 'amount' => $total],
            'tiles'       => [
                $this->tile('Discounts', $total, 'money'),
                $this->tile('Bills with a discount', $rows->count(), 'int'),
                $this->tile('Average off', $this->pct($total, $bills), 'pct', 'of these bills'),
                $this->tile('Biggest', $biggest['amount'] ?? null, 'money', $biggest['guest'] ?? ''),
            ],
            'chart'       => $this->chart('group', 'Discounts by staff', $staff, 'amount', 'money'),
        ];
    }

    // ── Shared ──────────────────────────────────────────────────────────────

    private function who(HotelBooking $b): array
    {
        return ['booking' => HotelBooking::reference($b->number), 'guest' => $b->customer?->name ?? $b->guest_name];
    }

    /** The first and last second of the period, in the app's timezone as times are saved. @return array{0: string, 1: string} */
    private function times(string $from, string $to, string $tz): array
    {
        $saved = fn (CarbonImmutable $at) => $at->setTimezone(config('app.timezone'))->toDateTimeString();

        return [$saved(CarbonImmutable::parse($from, $tz)->startOfDay()), $saved(CarbonImmutable::parse($to, $tz)->endOfDay())];
    }

    private function local(\DateTimeInterface|string $at, string $tz): CarbonImmutable
    {
        return CarbonImmutable::parse($at, config('app.timezone'))->setTimezone($tz);
    }

    /** @return list<string> */
    private function days(string $from, string $to): array
    {
        $days = [];
        for ($d = CarbonImmutable::parse($from); $d->format('Y-m-d') <= $to; $d = $d->addDay()) {
            $days[] = $d->format('Y-m-d');
        }

        return $days;
    }
}
