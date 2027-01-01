<?php

namespace Modules\Hotel\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBookingCharge;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelStockMove;
use Modules\Hotel\Services\Concerns\BuildsHotelReports;

/** Hotel items that were bought, lost and damaged, on the day the stock changed. HotelReportService adds the title and views. */
class HotelItemReportService
{
    use BuildsHotelReports;

    private const WORDS = ['buy' => 'Bought', 'sent_back' => 'Sent back', 'lost' => 'Lost by a guest', 'remove' => 'Removed', 'count' => 'Counted'];

    private const SUMS = ['bought', 'spent', 'lost', 'removed', 'missing', 'cost', 'paid'];

    public function report(Business $business, string $from, string $to, string $view, string $tz): array
    {
        $rows = $this->rows($business, $from, $to, $tz);
        $items = $rows->groupBy('key')->map(fn (Collection $own) => ['name' => $own->last()['item']] + $this->sum($own))
            ->filter(fn (array $r) => array_filter(array_diff_key($r, ['name' => 0])) !== [])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $sum = $this->sum($rows);
        $gone = $sum['lost'] + $sum['removed'] + $sum['missing'];

        $body = $view === 'list' ? $this->list($rows) : [
            'columns' => [
                $this->col('name', 'Item'), $this->col('bought', 'Bought', 'int'), $this->col('spent', 'Spent', 'money'), $this->col('lost', 'Lost by guests', 'int'),
                $this->col('removed', 'Removed', 'int'), $this->col('missing', 'Missing in count', 'int'), $this->col('cost', 'What they cost you', 'money'), $this->col('paid', 'Guests paid', 'money'),
            ],
            'rows'    => $items,
            'totals'  => $sum,
            'chart'   => $this->chart('group', 'Cost of lost, removed and missing items', $items, 'cost', 'money'),
        ];

        return $body + [
            'description' => 'Uses the price you last paid in Buy items. An item that was never bought there has no cost yet, so its cost is 0. '
                .'Guests paid is what is on their bills for lost or damaged items. Missing in count is below 0 when you counted more than the system had.',
            'tiles' => [
                $this->tile('Spent', $sum['spent'], 'money', 'less what was sent back'),
                $this->tile('Lost, removed and missing', $gone, 'int', $gone === 1 ? 'item' : 'items'),
                $this->tile('What they cost you', $sum['cost'], 'money'),
                $this->tile('Guests paid', $sum['paid'], 'money', 'for lost or damaged items'),
            ],
        ];
    }

    private function rows(Business $business, string $from, string $to, string $tz): Collection
    {
        $saved = fn (CarbonImmutable $at) => $at->setTimezone(config('app.timezone'))->toDateTimeString();
        $moves = HotelStockMove::where('business_id', $business->id)->whereIn('type', array_keys(self::WORDS))
            ->whereBetween('created_at', [$saved(CarbonImmutable::parse($from, $tz)->startOfDay()), $saved(CarbonImmutable::parse($to, $tz)->endOfDay())])
            ->orderBy('id')->get();
        $costs = HotelChargeItem::whereIn('id', $moves->pluck('item_id')->filter()->unique())->pluck('cost', 'id'); // for changes from before the first purchase
        $charges = HotelBookingCharge::whereIn('id', $moves->pluck('charge_id')->filter())->pluck('total', 'id'); // one taken off the bill is not paid

        return $moves->map(function (HotelStockMove $m) use ($costs, $charges, $tz): array {
            $each = (float) ($m->unit_cost ?? $costs[$m->item_id] ?? 0);
            $n = $m->type === 'count' ? -$m->change : $m->quantity;
            $gone = in_array($m->type, ['lost', 'remove', 'count'], true);
            $value = round($n * $each, 2);

            return [
                'at'      => CarbonImmutable::parse($m->created_at)->setTimezone($tz)->format('Y-m-d H:i:s'),
                'key'     => $m->item_id ?? $m->item_name, // the name stays when the item is deleted
                'item'    => $m->item_name,
                'what'    => $m->type === 'count' ? ($n > 0 ? 'Missing in count' : 'Found in count') : self::WORDS[$m->type],
                'number'  => abs($n),
                'value'   => $m->type === 'sent_back' || $n < 0 ? -abs($value) : $value,
                'note'    => implode(', ', array_filter([$m->room_name ? 'Room '.$m->room_name : null, $m->reason])),
                'by'      => (string) $m->user_name,
                'bought'  => match ($m->type) { 'buy' => $n, 'sent_back' => -$n, default => 0 },
                'spent'   => match ($m->type) { 'buy' => $value, 'sent_back' => -$value, default => 0.0 },
                'lost'    => $m->type === 'lost' ? $n : 0,
                'removed' => $m->type === 'remove' ? $n : 0,
                'missing' => $m->type === 'count' ? $n : 0,
                'cost'    => $gone ? $value : 0.0,
                'paid'    => round((float) ($charges[$m->charge_id] ?? 0), 2),
            ];
        })->reject(fn (array $r) => $r['number'] === 0)->values(); // a count that was right
    }

    private function list(Collection $rows): array
    {
        return [
            'columns' => [
                $this->col('at', 'When', 'datetime'), $this->col('item', 'Item'), $this->col('what', 'What happened'), $this->col('number', 'How many', 'int'),
                $this->col('value', 'Cost', 'money'), $this->col('paid', 'Guest paid', 'money'), $this->col('note', 'Note'), $this->col('by', 'By'),
            ],
            'rows'    => $rows->map(fn (array $r) => array_intersect_key($r, array_flip(['at', 'item', 'what', 'number', 'value', 'paid', 'note', 'by'])))->all(),
            'totals'  => ['paid' => round((float) $rows->sum('paid'), 2)],
            'chart'   => null,
        ];
    }

    /** @return array<string, int|float> */
    private function sum(Collection $rows): array
    {
        return array_combine(self::SUMS, array_map(fn (string $k) => in_array($k, ['spent', 'cost', 'paid'], true) ? round((float) $rows->sum($k), 2) : (int) $rows->sum($k), self::SUMS));
    }
}
