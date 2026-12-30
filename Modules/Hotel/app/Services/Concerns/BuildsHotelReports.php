<?php

namespace Modules\Hotel\Services\Concerns;

use Carbon\CarbonImmutable;

/** The small pieces every hotel report is made of. */
trait BuildsHotelReports
{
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
