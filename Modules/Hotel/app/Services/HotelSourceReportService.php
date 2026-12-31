<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingLine;
use Modules\Hotel\Models\HotelStay;
use Modules\Hotel\Models\HotelTour;
use Modules\Hotel\Models\HotelWebsitePayoutLine;
use Modules\Hotel\Services\Concerns\BuildsHotelReports;

/** Where the guests booked: income and commission by source. Finished bookings, on the day the bill was closed. HotelReportService adds the title and views. */
class HotelSourceReportService
{
    use BuildsHotelReports;

    private const SUMS = ['bookings', 'nights', 'income', 'commission', 'net', 'waiting'];

    public function report(Business $business, string $from, string $to, string $view, string $tz): array
    {
        $rows = $this->rows($business, $from, $to, $tz);
        $sum = $this->sum($rows);
        $by = fn (string $key) => $rows->groupBy($key)->map(fn (Collection $own, string $name) => ['name' => $name] + $this->sum($own));
        $sources = $by('source')->sortByDesc('income')->values()->all();

        $body = match ($view) {
            'source' => $this->table($view, $sources, $sum),
            'month'  => $this->table($view, $by('month')->sortKeys()->values()->all(), $sum),
            'list'   => $this->list($rows, $sum),
        };

        return $body + [
            'description' => 'Bookings count on the day the bill was closed at check-out. A cancelled booking or no-show counts when the hotel kept money or the website still pays. '
                .'Of tours and taxis only the commission of the hotel is income. The commission of a website is known after you mark its money as received in Agents & Companies > Websites.',
            'tiles' => [
                $this->tile('Income', $sum['income'], 'money'),
                $this->tile('Website commission', $sum['commission'], 'money'),
                $this->tile('After commission', $sum['net'], 'money'),
                $this->tile('Not received yet', $sum['waiting'], 'money', 'from the websites'),
            ],
        ];
    }

    private function rows(Business $business, string $from, string $to, string $tz): Collection
    {
        $saved = fn (CarbonImmutable $at) => $at->setTimezone(config('app.timezone'))->toDateTimeString();
        $times = [$saved(CarbonImmutable::parse($from, $tz)->startOfDay()), $saved(CarbonImmutable::parse($to, $tz)->endOfDay())];
        $bookings = HotelBooking::with(HotelBooking::PARTS)->where('business_id', $business->id)->whereHas('sale', fn ($q) => $q->whereBetween('sold_at', $times))->get();
        $received = HotelWebsitePayoutLine::whereHas('payout', fn ($q) => $q->where('business_id', $business->id)->whereNull('cancelled_at'))
            ->whereIn('booking_id', $bookings->pluck('id'))->get()->keyBy('booking_id');

        return $bookings->map(function (HotelBooking $b) use ($received, $tz): array {
            $closed = in_array($b->status, ['cancelled', 'no_show'], true);
            $companies = $closed ? 0.0 : (float) $b->roomTours->sum(fn (HotelTour $t) => (float) $t->price - (float) $t->commission);
            $income = round((float) $b->sale->total - $companies, 2);
            $line = $received->get($b->id);
            $commission = $line ? round((float) $line->owed - (float) $line->amount, 2) : 0.0;
            $day = CarbonImmutable::parse($b->sale->sold_at, config('app.timezone'))->setTimezone($tz)->format('Y-m-d');

            return [
                'day' => $day, 'month' => substr($day, 0, 7), 'source' => $b->sourceName(), 'booking' => HotelBooking::reference($b->number), 'ref' => (string) $b->source_ref,
                'guest' => (string) ($b->customer?->name ?? $b->guest_name), 'bookings' => 1,
                'nights' => $closed ? 0 : (int) $b->check_in->diffInDays($b->check_out) * (int) $b->lines->sum(fn (HotelBookingLine $l) => $l->rooms)
                    - (int) $b->stays->sum(fn (HotelStay $s) => $s->added_on ? $b->check_in->diffInDays($s->added_on) : 0), // rooms added during the stay
                'income' => $income, 'commission' => $commission, 'net' => round($income - $commission, 2), 'waiting' => $line ? 0.0 : $b->websitePart(),
            ];
        })->sortBy([['day', 'asc'], ['booking', 'asc']])->values();
    }

    private function table(string $view, array $rows, array $sum): array
    {
        return [
            'columns' => [$this->nameCol($view, 'Booked from'), $this->col('bookings', 'Bookings', 'int'), $this->col('nights', 'Nights', 'int'), ...$this->moneyCols()],
            'rows'    => $rows,
            'totals'  => $sum,
            'chart'   => $view === 'month' ? $this->chart('time', 'After commission', $rows, 'net', 'money', 'month') : $this->chart('group', 'After commission', $rows, 'net', 'money'),
        ];
    }

    private function list(Collection $rows, array $sum): array
    {
        return [
            'columns' => [$this->col('day', 'Day', 'date'), $this->col('source', 'Booked from'), $this->col('booking', 'Booking'), $this->col('ref', 'Their number'), $this->col('guest', 'Guest'), ...$this->moneyCols()],
            'rows'    => $rows->all(),
            'totals'  => array_diff_key($sum, ['bookings' => 0, 'nights' => 0]),
            'chart'   => null,
        ];
    }

    private function moneyCols(): array
    {
        return [$this->col('income', 'Income', 'money'), $this->col('commission', 'Commission', 'money'), $this->col('net', 'After commission', 'money'), $this->col('waiting', 'Not received yet', 'money')];
    }

    /** @return array<string, int|float> */
    private function sum(Collection $rows): array
    {
        return array_combine(self::SUMS, array_map(fn (string $k) => in_array($k, ['bookings', 'nights'], true) ? (int) $rows->sum($k) : round((float) $rows->sum($k), 2), self::SUMS));
    }
}
