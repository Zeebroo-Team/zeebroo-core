<?php

namespace Modules\Hotel\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelCleaning;

/** Finished cleanings: who cleaned which room and when, and the totals per cleaner. */
class HotelCleaningHistoryService
{
    /** Longer than this, somebody forgot to click Clean: not counted in the average time. */
    private const MAX_MINUTES = 240;

    public function page(Business $business, string $from, string $to, string $q): LengthAwarePaginator
    {
        return $this->query($business, $from, $to, $q)->orderByDesc('day')->orderByDesc('done_at')->orderByDesc('id')->paginate(50);
    }

    /** @return list<array{name: string|null, rooms: int, dirty: int, daily: int, minutes: int|null}> most rooms first */
    public function byCleaner(Business $business, string $from, string $to, string $q): array
    {
        $rows = [];
        foreach ($this->query($business, $from, $to, $q)->select('id', 'staff_name', 'kind', 'started_at', 'done_at')->lazyById(1000) as $c) {
            $key = mb_strtolower((string) $c->staff_name);
            $rows[$key] ??= ['name' => $c->staff_name, 'rooms' => 0, 'dirty' => 0, 'daily' => 0, 'times' => []];
            $rows[$key]['rooms']++;
            $rows[$key][$c->kind]++;
            $minutes = $this->minutes($c);
            if ($minutes !== null && $minutes <= self::MAX_MINUTES) {
                $rows[$key]['times'][] = $minutes;
            }
        }

        return collect($rows)->map(fn (array $r) => [
            'name'    => $r['name'],
            'rooms'   => $r['rooms'],
            'dirty'   => $r['dirty'],
            'daily'   => $r['daily'],
            'minutes' => $r['times'] ? (int) round(array_sum($r['times']) / count($r['times'])) : null,
        ])->sortBy([['rooms', 'desc'], ['name', 'asc']])->values()->all();
    }

    /** Null when nobody clicked Start cleaning. */
    public function minutes(HotelCleaning $c): ?int
    {
        return $c->started_at ? (int) round(abs($c->started_at->diffInSeconds($c->done_at)) / 60) : null;
    }

    private function query(Business $business, string $from, string $to, string $q): Builder
    {
        return HotelCleaning::where('business_id', $business->id)->whereNotNull('done_at')
            ->whereDate('day', '>=', $from)->whereDate('day', '<=', $to)
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('room_name', 'like', "%$q%")->orWhere('staff_name', 'like', "%$q%")));
    }
}
