<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelTour;
use Modules\Hotel\Services\Concerns\BuildsHotelReports;

/** Commission from tours and taxis. Only what is done counts, on the day of the service. HotelReportService adds the title and views. */
class HotelTourReportService
{
    use BuildsHotelReports;

    /** @return array<string, float> commission by day */
    public function commissionByDay(Business $business, string $from, string $to): array
    {
        return $this->done($business, $from, $to)->groupBy(fn (HotelTour $t) => $t->service_date->format('Y-m-d'))
            ->map(fn (Collection $own) => round((float) $own->sum('commission'), 2))->all();
    }

    public function report(Business $business, string $from, string $to, string $view): array
    {
        $tours = $this->done($business, $from, $to)->load('company', 'booking.customer');
        $sum = $this->sum($tours);
        $companies = $this->by($tours, fn (HotelTour $t) => $t->company->name);

        $body = match ($view) {
            'month'   => $this->table($view, 'Month', $tours->groupBy(fn (HotelTour $t) => $t->service_date->format('Y-m'))->sortKeys()
                ->map(fn (Collection $own, string $month) => ['name' => $month] + $this->sum($own))->values()->all(), $sum),
            'company' => $this->table($view, 'Service provider', $companies, $sum),
            'service' => $this->table($view, 'Service', $this->by($tours, fn (HotelTour $t) => $t->name), $sum),
            'list'    => $this->list($tours, $sum),
        };

        return $body + [
            'description' => 'Only tours and taxis that are done count, on the day of the service. The commission is what the hotel keeps; the rest of the price belongs to the service provider.',
            'tiles'       => [
                $this->tile('Commission', $sum['commission'], 'money'),
                $this->tile('Tours and taxis', $sum['count'], 'int'),
                $this->tile('Guests paid', $sum['price'], 'money', 'to the hotel or the provider'),
                $this->tile('Best provider', $companies[0]['name'] ?? null, 'text'),
            ],
        ];
    }

    private function table(string $view, string $label, array $rows, array $sum): array
    {
        return [
            'columns' => [$this->nameCol($view, $label), $this->col('count', 'Bookings', 'int'), $this->col('price', 'Guest price', 'money'),
                $this->col('company_part', 'For the provider', 'money'), $this->col('commission', 'Commission', 'money')],
            'rows'    => $rows,
            'totals'  => $sum,
            'chart'   => $view === 'month' ? $this->chart('time', 'Commission', $rows, 'commission', 'money', 'month') : $this->chart('group', 'Commission', $rows, 'commission', 'money'),
        ];
    }

    private function list(Collection $tours, array $sum): array
    {
        return [
            'columns' => [$this->col('day', 'Day', 'date'), $this->col('name', 'Service'), $this->col('company', 'Provider'), $this->col('booking', 'Booking'), $this->col('guest', 'Guest'),
                $this->col('paid', 'Paid'), $this->col('price', 'Guest price', 'money'), $this->col('commission', 'Commission', 'money')],
            'rows'    => $tours->map(fn (HotelTour $t) => [
                'day' => $t->service_date->format('Y-m-d'), 'name' => $t->name, 'company' => $t->company->name,
                'booking' => HotelBooking::reference($t->booking->number), 'guest' => (string) ($t->booking->customer?->name ?? $t->booking->guest_name),
                'paid' => $t->pay_by === 'room' ? 'On the room bill' : 'To the provider', 'price' => (float) $t->price, 'commission' => (float) $t->commission,
            ])->values()->all(),
            'totals'  => ['price' => $sum['price'], 'commission' => $sum['commission']],
            'chart'   => null,
        ];
    }

    /** @return list<array<string, mixed>> the most commission first */
    private function by(Collection $tours, \Closure $name): array
    {
        return $tours->groupBy($name)->map(fn (Collection $own, string $key) => ['name' => $key] + $this->sum($own))->sortByDesc('commission')->values()->all();
    }

    /** @return array{count: int, price: float, company_part: float, commission: float} */
    private function sum(Collection $tours): array
    {
        $price = round((float) $tours->sum('price'), 2);
        $commission = round((float) $tours->sum('commission'), 2);

        return ['count' => $tours->count(), 'price' => $price, 'company_part' => round($price - $commission, 2), 'commission' => $commission];
    }

    private function done(Business $business, string $from, string $to): \Illuminate\Database\Eloquent\Collection
    {
        return HotelTour::where('business_id', $business->id)->where('status', 'done')
            ->whereDate('service_date', '>=', $from)->whereDate('service_date', '<=', $to)->orderBy('service_date')->orderBy('id')->get();
    }
}
