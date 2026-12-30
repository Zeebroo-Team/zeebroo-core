<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelRoom;
use Modules\Hotel\Models\HotelRoomType;

/**
 * Hotel > Reports, in the same shape as the restaurant reports: columns, rows, totals, tiles
 * and a chart. Dates are Y-m-d strings in the hotel's own time.
 *
 * Rules shared by all of them:
 *  - only guests who checked in count, up to tonight;
 *  - rooms and packages are shared over the nights of the stay. When the guest leaves early but
 *    pays in full, the nights that were not used count on the last night;
 *  - extra charges and restaurant orders count on the day they were added;
 *  - discount, service charge and tax are shared over what they were worked out on, to the cent,
 *    so the days of a stay always add up to its bill;
 *  - occupancy uses the rooms of today, out of order rooms included: no history is kept.
 */
class HotelReportService
{
    /** The first view of each report is its default. */
    private const VIEWS = [
        'overview'   => ['list' => 'Overview'],
        'occupancy'  => ['day' => 'By day', 'month' => 'By month', 'type' => 'By room type'],
        'income'     => ['day' => 'By day', 'month' => 'By month'],
        'room-types' => ['list' => 'Room types'],
    ];

    private const TITLES = ['overview' => 'Hotel Overview', 'occupancy' => 'Occupancy', 'income' => 'Hotel Income', 'room-types' => 'Room Types'];

    private const PARTS = ['rooms' => 'Rooms', 'packages' => 'Packages', 'charges' => 'Extra charges', 'restaurant' => 'Restaurant',
        'discount' => 'Discounts', 'service' => 'Service charge', 'tax' => 'Tax'];

    private const SALES_NOTE = 'The Sales tab counts the whole bill at check-out, so its totals can be different.';

    /** Longer periods are shown by month in the overview. */
    private const DAILY_MAX = 62;

    public function __construct(private readonly HotelAvailabilityService $availability) {}

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::VIEWS);
    }

    /** @param string $to not after $today */
    public function report(Business $business, string $key, string $from, string $to, ?string $view, string $today): array
    {
        $views = self::VIEWS[$key];
        $view = isset($views[$view ?? '']) ? $view : array_key_first($views);
        $data = $this->figures($business, $from, $to, $today);

        $body = match ($key) {
            'overview'   => $this->overview($business, $data, $from, $to, $today),
            'occupancy'  => $this->occupancy($business, $data, $view),
            'income'     => $this->income($data, $view),
            'room-types' => $this->roomTypes($business, $data),
        };

        return $body + [
            'report'       => $key,
            'title'        => self::TITLES[$key].(count($views) > 1 ? ' - '.$views[$view] : ''),
            'view'         => $view,
            'views'        => array_map(fn ($k, $label) => ['key' => $k, 'label' => $label], array_keys($views), $views),
            'filters'      => ['from' => $from, 'to' => $to],
            'filter_line'  => $this->period($from, $to),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    // ── Reports ─────────────────────────────────────────────────────────────

    private function overview(Business $business, array $data, string $from, string $to, string $today): array
    {
        $length = count($data['days']);
        $start = CarbonImmutable::parse($from);
        $beforeFrom = $start->subDays($length)->format('Y-m-d');
        $beforeTo = $start->subDay()->format('Y-m-d');
        $now = $this->sum($data);
        $before = $this->sum($this->figures($business, $beforeFrom, $beforeTo, $today));

        $by = $length > self::DAILY_MAX ? 'month' : 'day';
        $rows = array_map(fn (array $r) => ['name' => $r['name'], 'full' => $r['full'], 'pct' => $r['pct'], 'income' => $r['total']], $this->grouped($data, $by));
        [$owed, $bills] = $this->toCollect($business);
        $sold = array_filter($data['sold'], fn (array $t) => $t['nights'] > 0);
        usort($sold, fn (array $a, array $b) => $b['nights'] <=> $a['nights']);

        return [
            'description' => 'Before means '.$this->period($beforeFrom, $beforeTo).'. Income includes service charge and tax. '
                .'The average room price is after discounts, without packages, service charge and tax. '.self::SALES_NOTE,
            'columns' => [$this->nameCol($by), $this->col('full', $by === 'day' ? 'Rooms full' : 'Nights full', 'int'), $this->col('pct', '% full', 'pct'), $this->col('income', 'Income', 'money')],
            'rows'    => $rows,
            'totals'  => ['full' => $now['full'], 'pct' => $now['pct'], 'income' => $now['total']],
            'tiles'   => [
                $this->tile('Rooms full', $now['pct'], 'pct') + ['before' => $before['pct']],
                $this->tile('Income', $now['total'], 'money') + ['before' => $before['total']],
                $this->tile('Average room price', $now['average'], 'money') + ['before' => $before['average']],
                $this->tile('Still to collect', $owed, 'money', $bills === 0 ? 'every bill is paid' : 'now, from '.$bills.($bills === 1 ? ' guest' : ' guests')),
            ],
            'chart'   => $this->chart('time', 'Income', $rows, 'income', 'money', $by),
            'panels'  => [
                'income' => array_values(array_filter(
                    array_map(fn (string $k, string $label) => ['name' => $label, 'amount' => $now[$k]], array_keys(self::PARTS), self::PARTS),
                    fn (array $p) => $p['amount'] != 0,
                )),
                'types'  => array_map(fn (array $t) => ['name' => $t['name'], 'nights' => $t['nights']], array_slice($sold, 0, 5)),
            ],
        ];
    }

    private function occupancy(Business $business, array $data, string $view): array
    {
        $sum = $this->sum($data);
        $days = $this->grouped($data, 'day');
        $rows = $view === 'type' ? $this->occupancyByType($business, $data) : $this->grouped($data, $view);
        $rows = array_map(fn (array $r) => array_intersect_key($r, array_flip(['name', 'available', 'full', 'empty', 'pct'])), $rows);
        $best = array_reduce($days, fn (?array $a, array $b) => $a === null || $b['full'] > $a['full'] ? $b : $a);
        $nights = $view !== 'day';

        return [
            'description' => 'Uses the rooms you have today, out of order rooms included. Older days can look emptier if you added rooms later.',
            'columns' => [
                $this->nameCol($view, 'Room type'),
                $this->col('available', $nights ? 'Room nights' : 'Rooms', 'int'),
                $this->col('full', $nights ? 'Nights full' : 'Full', 'int'),
                $this->col('empty', $nights ? 'Nights empty' : 'Empty', 'int'),
                $this->col('pct', '% full', 'pct'),
            ],
            'rows'    => $rows,
            'totals'  => array_intersect_key($sum, array_flip(['available', 'full', 'empty', 'pct'])),
            'tiles'   => [
                $this->tile('Rooms full', $sum['pct'], 'pct'),
                $this->tile('Nights full', $sum['full'], 'int', 'of '.number_format($sum['available']).' room nights'),
                $this->tile('Nights empty', $sum['empty'], 'int'),
                $this->tile('Fullest night', $best && $best['full'] > 0 ? CarbonImmutable::parse($best['name'])->format('j M Y') : null, 'text',
                    $best && $best['full'] > 0 ? $best['full'].' of '.$best['available'].' rooms' : ''),
            ],
            'chart'   => $view === 'type' ? $this->chart('group', 'Rooms full by type', $rows, 'pct', 'pct') : $this->chart('time', 'Rooms full', $rows, 'pct', 'pct', $view),
        ];
    }

    private function income(array $data, string $view): array
    {
        $sum = $this->sum($data);
        $keys = [...array_keys(self::PARTS), 'total'];
        $rows = array_map(fn (array $r) => array_intersect_key($r, array_flip(['name', ...$keys])), $this->grouped($data, $view));

        return [
            'description' => 'Rooms and packages count on each night of the stay, extra charges and restaurant orders on the day they were added. '
                .self::SALES_NOTE.' Advances kept from cancelled bookings are not in this report.',
            'columns' => [$this->nameCol($view), ...array_map(fn (string $k, string $label) => $this->col($k, $label, 'money'), array_keys(self::PARTS), self::PARTS), $this->col('total', 'Total', 'money')],
            'rows'    => $rows,
            'totals'  => array_intersect_key($sum, array_flip($keys)),
            'tiles'   => [
                $this->tile('Total income', $sum['total'], 'money', 'with service charge and tax'),
                $this->tile('Rooms and packages', round($sum['rooms'] + $sum['packages'], 2), 'money', 'before discounts'),
                $this->tile('Extra charges', $sum['charges'], 'money', 'before discounts'),
                $this->tile('Restaurant', $sum['restaurant'], 'money', 'charged to rooms'),
                $this->tile('Discounts', $sum['discount'], 'money'),
            ],
            'chart'   => $this->chart('time', 'Income', $rows, 'total', 'money', $view),
        ];
    }

    private function roomTypes(Business $business, array $data): array
    {
        $rooms = HotelRoom::where('business_id', $business->id)->get(['room_type_id'])->countBy('room_type_id');
        $rows = [];
        foreach ($this->typeNames($business) as $id => $name) {
            $rows[$id] = ['name' => $name, 'rooms' => $rooms[$id] ?? 0, 'nights' => 0, 'income' => 0.0];
        }
        foreach ($data['sold'] as $key => $t) {
            $rows[$key] ??= ['name' => $t['name'].' (deleted)', 'rooms' => 0];
            $rows[$key] = ['nights' => $t['nights'], 'income' => $t['income']] + $rows[$key];
        }
        $income = round(array_sum(array_column($rows, 'income')), 2);
        $nights = array_sum(array_column($rows, 'nights'));
        $rows = array_map(fn (array $r) => $r + ['average' => $this->average($r['income'], $r['nights']), 'share' => $this->pct($r['income'], $income)], array_values($rows));
        usort($rows, fn (array $a, array $b) => [$b['income'], $b['nights']] <=> [$a['income'], $a['nights']]);
        $most = $rows ? array_reduce($rows, fn (?array $a, array $b) => $a === null || $b['nights'] > $a['nights'] ? $b : $a) : null;

        return [
            'description' => 'Room prices only: after discounts, without packages, service charge and tax. A guest who was moved to another type counts under the type they booked. '.self::SALES_NOTE,
            'columns' => [
                $this->col('name', 'Room type'), $this->col('rooms', 'Rooms', 'int'), $this->col('nights', 'Nights sold', 'int'),
                $this->col('income', 'Income', 'money'), $this->col('average', 'Average per night', 'money'), $this->col('share', '% of income', 'pct'),
            ],
            'rows'    => $rows,
            'totals'  => ['rooms' => array_sum(array_column($rows, 'rooms')), 'nights' => $nights, 'income' => $income, 'average' => $this->average($income, $nights)],
            'tiles'   => [
                $this->tile('Room income', $income, 'money'),
                $this->tile('Nights sold', $nights, 'int'),
                $this->tile('Average per night', $this->average($income, $nights), 'money'),
                $this->tile('Most nights', $most && $most['nights'] > 0 ? $most['name'] : null, 'text', $most && $most['nights'] > 0 ? $most['nights'].($most['nights'] === 1 ? ' night' : ' nights') : ''),
            ],
            'chart'   => $this->chart('group', 'Income by room type', $rows, 'income', 'money'),
        ];
    }

    // ── Figures ─────────────────────────────────────────────────────────────

    /**
     * Everything the reports are made of, for the days $from to $to.
     *
     * @return array{rooms: int, days: array<string, array<string, float|int>>, used: array<int|string, int>, sold: array<int|string, array{name: string, nights: int, income: float}>}
     *         used: nights by the type of the room the guest was in; sold: by the type that was booked
     */
    private function figures(Business $business, string $from, string $to, string $today): array
    {
        $next = fn (string $day) => CarbonImmutable::parse($day)->addDay()->format('Y-m-d');
        $days = array_fill_keys($this->availability->nights($from, $next($to)), ['full' => 0, 'net_rooms' => 0.0] + array_fill_keys(array_keys(self::PARTS), 0.0));
        $names = $this->typeNames($business);
        $used = $sold = [];

        foreach ($this->bookings($business, $from, $to) as $b) {
            $in = $b->check_in->format('Y-m-d');
            $end = $b->status === 'checked_in' ? $b->until($today) : ($b->stays->max('left_on')?->format('Y-m-d') ?? $b->check_out->format('Y-m-d'));
            foreach ($this->availability->nights(max($in, $from), min($end, $next($to))) as $night) {
                $days[$night]['full'] += $b->stays->count();
                foreach ($b->stays as $s) {
                    $used[(int) $s->room_type_id] = ($used[(int) $s->room_type_id] ?? 0) + 1;
                }
                foreach ($b->lines as $l) {
                    $key = $this->soldKey($l->room_type_id, $l->type_name);
                    $sold[$key] ??= ['name' => $names[$l->room_type_id] ?? $l->type_name, 'nights' => 0, 'income' => 0.0];
                    $sold[$key]['nights'] += $l->rooms;
                }
            }
            foreach ($this->billByDay($b, $in, $end) as $e) {
                if (! isset($days[$e['day']])) {
                    continue;
                }
                $day = &$days[$e['day']];
                $day[$e['part']] += $e['amount'];
                $day['discount'] -= $e['discount'];
                $day['service'] += $e['service'];
                $day['tax'] += $e['tax'];
                if ($e['part'] === 'rooms') {
                    $day['net_rooms'] += $e['amount'] - $e['discount'];
                    $sold[$e['type']] ??= ['name' => $e['name'], 'nights' => 0, 'income' => 0.0];
                    $sold[$e['type']]['income'] += $e['amount'] - $e['discount'];
                }
                unset($day);
            }
        }

        return [
            'rooms' => HotelRoom::where('business_id', $business->id)->count(),
            'days'  => $days,
            'used'  => $used,
            'sold'  => array_map(fn (array $t) => ['income' => round($t['income'], 2)] + $t, $sold),
        ];
    }

    /** Bookings of guests who checked in, with a night, an extra charge or a restaurant order in the period. */
    private function bookings(Business $business, string $from, string $to): iterable
    {
        $added = fn (Builder $q) => $q->whereDate('charged_on', '>=', $from)->whereDate('charged_on', '<=', $to);

        return HotelBooking::with('lines', 'stays', 'charges', 'restaurantBills')->where('business_id', $business->id)
            ->whereIn('status', ['checked_in', 'checked_out'])
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $n) => $n->whereDate('check_in', '<=', $to)->where(fn (Builder $o) => $o->whereDate('check_out', '>=', $from)
                    ->orWhere('status', 'checked_in')->orWhereHas('stays', fn (Builder $s) => $s->whereDate('left_on', '>=', $from))))
                ->orWhereHas('charges', $added)->orWhereHas('restaurantBills', $added))
            ->lazyById(200);
    }

    /**
     * The bill of a booking, part by part and day by day.
     *
     * @return list<array{day: string, part: string, amount: float, discount: float, service: float, tax: float, type?: int|string, name?: string}>
     */
    private function billByDay(HotelBooking $b, string $in, string $end): array
    {
        $nights = $this->availability->nights($in, $b->check_out->format('Y-m-d'));
        $last = $end > $in ? CarbonImmutable::parse($end)->subDay()->format('Y-m-d') : $in;
        $perNight = fn (float $amount, array $entry) => array_map(
            fn (string $night, float $part) => $entry + ['day' => min($night, $last), 'amount' => $part],
            $nights, $this->spread($amount, array_fill(0, count($nights), 1.0)),
        );

        $entries = [];
        foreach ($b->lines as $l) {
            array_push($entries, ...$perNight((float) $l->total, ['part' => 'rooms', 'type' => $this->soldKey($l->room_type_id, $l->type_name), 'name' => $l->type_name]));
        }
        array_push($entries, ...$perNight((float) $b->package_total, ['part' => 'packages']));
        foreach ($b->charges as $c) {
            $entries[] = ['part' => 'charges', 'day' => $c->charged_on->format('Y-m-d'), 'amount' => (float) $c->total];
        }

        $bill = $b->bill();
        $base = round($bill['subtotal'] - $bill['discount'], 2);
        $service = round($base * (float) $b->service_percent / 100, 2); // as in HotelBooking::addOns()
        $tax = round(array_sum(array_column($bill['add_ons'], 'amount')) - $service, 2);
        $discounts = $this->spread($bill['discount'], array_column($entries, 'amount'));
        $net = array_map(fn (array $e, float $d) => $e['amount'] - $d, $entries, $discounts);
        $services = $this->spread($service, $net);
        $taxes = $this->spread($tax, $net);
        foreach ($entries as $i => $e) {
            $entries[$i] += ['discount' => $discounts[$i], 'service' => $services[$i], 'tax' => $taxes[$i]];
        }
        foreach ($b->restaurantBills as $r) {
            $entries[] = ['part' => 'restaurant', 'day' => $r->charged_on->format('Y-m-d'), 'amount' => (float) $r->amount, 'discount' => 0.0, 'service' => 0.0, 'tax' => 0.0];
        }

        return $entries;
    }

    /**
     * Share an amount by weight, in whole cents that add up to the amount.
     *
     * @param list<float> $weights
     * @return list<float>
     */
    private function spread(float $amount, array $weights): array
    {
        $all = array_sum($weights);
        $seen = $given = 0.0;

        return array_map(function (float $w) use ($amount, $all, &$seen, &$given): float {
            $seen += $w;
            $share = $all > 0 ? round($amount * $seen / $all, 2) - $given : 0.0;
            $given += $share;

            return round($share, 2);
        }, $weights);
    }

    /** What guests still have to pay now: open bills, and bills left as customer credit. @return array{0: float, 1: int} */
    private function toCollect(Business $business): array
    {
        $due = HotelBooking::with('lines', 'charges', 'restaurantBills', 'payments', 'sale')->where('business_id', $business->id)
            ->where(fn (Builder $q) => $q->where('status', 'checked_in')->orWhere('bill_reopened', true)
                ->orWhere(fn (Builder $c) => $c->where('status', 'checked_out')->whereHas('sale', fn (Builder $s) => $s->where('payment_method', 'credit'))))
            ->get()
            ->map(fn (HotelBooking $b) => $b->billIsOpen() ? round($b->bill()['total'] - $b->paid(), 2) : (float) $b->sale->creditDue())
            ->filter(fn (float $v) => $v > 0);

        return [round($due->sum(), 2), $due->count()];
    }

    // ── Rows ────────────────────────────────────────────────────────────────

    /** @return list<array<string, mixed>> a row per day or month, with every figure */
    private function grouped(array $data, string $by): array
    {
        $groups = [];
        foreach ($data['days'] as $day => $figures) {
            $groups[$by === 'month' ? substr($day, 0, 7) : $day][$day] = $figures;
        }

        return array_map(fn (string $name, array $days) => ['name' => $name] + $this->sum(['days' => $days] + $data), array_keys($groups), $groups);
    }

    /** @return array<string, float|int|null> */
    private function sum(array $data): array
    {
        $sum = [];
        foreach (array_keys(self::PARTS) as $part) {
            $sum[$part] = round(array_sum(array_column($data['days'], $part)), 2);
        }
        $full = array_sum(array_column($data['days'], 'full'));

        return $sum + ['total' => round(array_sum($sum), 2), 'average' => $this->average(array_sum(array_column($data['days'], 'net_rooms')), $full)]
            + $this->fill($data['rooms'] * count($data['days']), $full);
    }

    private function occupancyByType(Business $business, array $data): array
    {
        $rooms = HotelRoom::where('business_id', $business->id)->get(['room_type_id'])->countBy(fn (HotelRoom $r) => (int) $r->room_type_id);
        $names = $this->typeNames($business);
        if ($rooms->has(0) || isset($data['used'][0])) {
            $names[0] = 'No room type';
        }

        return array_map(
            fn (int $id, string $name) => ['name' => $name] + $this->fill(($rooms[$id] ?? 0) * count($data['days']), $data['used'][$id] ?? 0),
            array_keys($names), $names,
        );
    }

    /** Rooms deleted later can make a night fuller than the hotel is today. */
    private function fill(int $available, int $full): array
    {
        $available = max($available, $full);

        return ['available' => $available, 'full' => $full, 'empty' => $available - $full, 'pct' => $this->pct($full, $available)];
    }

    /** @return array<int, string> */
    private function typeNames(Business $business): array
    {
        return HotelRoomType::where('business_id', $business->id)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** A deleted room type is known by its name only. */
    private function soldKey(?int $typeId, string $name): int|string
    {
        return $typeId ?? 'deleted '.$name;
    }

    /** kind "time": every point in order; "group": the ten biggest. */
    private function chart(string $kind, string $title, array $rows, string $key, string $type, string $by = ''): ?array
    {
        if ($kind === 'group') {
            $rows = array_filter($rows, fn (array $r) => $r[$key] > 0);
            usort($rows, fn (array $a, array $b) => $b[$key] <=> $a[$key]);
            $rows = array_slice($rows, 0, 10);
        }
        $label = fn (string $name) => match ($by) {
            'day'   => CarbonImmutable::parse($name)->format('j M'),
            'month' => CarbonImmutable::parse($name.'-01')->format('M Y'),
            default => $name,
        };

        return $rows === [] ? null : ['kind' => $kind, 'title' => $title, 'type' => $type, 'max' => $type === 'pct' ? 100 : null,
            'points' => array_map(fn (array $r) => ['label' => $label($r['name']), 'value' => $r[$key]], $rows)];
    }

    private function nameCol(string $view, string $label = ''): array
    {
        return match ($view) {
            'day'   => $this->col('name', 'Day', 'date'),
            'month' => $this->col('name', 'Month', 'month'),
            default => $this->col('name', $label),
        };
    }

    private function col(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }

    private function tile(string $label, mixed $value, string $type, string $sub = ''): array
    {
        return ['label' => $label, 'value' => $value, 'type' => $type, 'sub' => $sub];
    }

    private function average(float $income, int $nights): ?float
    {
        return $nights > 0 ? round($income / $nights, 2) : null;
    }

    private function pct(float $part, float $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }

    private function period(string $from, string $to): string
    {
        $nice = fn (string $day) => CarbonImmutable::parse($day)->format('j M Y');

        return $from === $to ? $nice($from) : $nice($from).' - '.$nice($to);
    }
}
