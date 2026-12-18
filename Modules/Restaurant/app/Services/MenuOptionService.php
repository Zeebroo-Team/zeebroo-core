<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Restaurant\Models\MenuItem;

/**
 * Menu item options ("Size: pick 1", "Extras: up to 3"): cleaning what the
 * menu editor saves, and checking + pricing what the till picked.
 */
class MenuOptionService
{
    public const MAX_GROUPS  = 20;
    public const MAX_OPTIONS = 40;

    /**
     * @param  array<int, mixed>  $groups  [{id?, name, min, max, options: [{id?, name, price}]}]
     * @return list<array{id: string, name: string, min: int, max: int, options: list<array{id: string, name: string, price: float}>}>
     */
    public function sanitize(array $groups): array
    {
        $out = [];
        foreach (array_slice($groups, 0, self::MAX_GROUPS) as $g) {
            if (! is_array($g)) {
                continue;
            }
            $name = trim(mb_substr((string) ($g['name'] ?? ''), 0, 60));

            $options = [];
            foreach (array_slice((array) ($g['options'] ?? []), 0, self::MAX_OPTIONS) as $o) {
                if (! is_array($o)) {
                    continue;
                }
                $oName = trim(mb_substr((string) ($o['name'] ?? ''), 0, 60));
                if ($oName === '') {
                    continue;
                }
                $options[] = [
                    'id'    => $this->id($o['id'] ?? null),
                    'name'  => $oName,
                    // Price change; a negative one ("Small -100") is allowed.
                    'price' => round(max(-9999999, min(9999999, (float) ($o['price'] ?? 0))), 2),
                ];
            }

            if ($name === '' || $options === []) {
                continue;
            }

            $count = count($options);
            // max 0 = no limit; min can't exceed what can be picked.
            $max = max(0, min($count, (int) ($g['max'] ?? 0)));
            $min = max(0, min($max ?: $count, (int) ($g['min'] ?? 0)));

            $out[] = [
                'id'      => $this->id($g['id'] ?? null),
                'name'    => $name,
                'min'     => $min,
                'max'     => $max,
                'options' => $options,
            ];
        }

        return $out;
    }

    /**
     * Check the picked option ids against the item's groups.
     *
     * @param  list<string>  $optionIds
     * @return array{lines: list<array{group: string, name: string, price: float}>, delta: float}
     */
    public function resolve(MenuItem $item, array $optionIds): array
    {
        $picked = array_flip(array_map('strval', $optionIds));
        $lines  = [];
        $delta  = 0.0;
        $known  = 0;

        foreach ($item->option_groups ?? [] as $g) {
            $inGroup = array_values(array_filter($g['options'] ?? [], fn ($o) => isset($picked[(string) $o['id']])));
            $n       = count($inGroup);
            $known  += $n;

            if ($n < (int) ($g['min'] ?? 0)) {
                throw ValidationException::withMessages([
                    'items' => (int) $g['min'] === 1
                        ? "Choose a {$g['name']} for {$item->name}."
                        : "Choose at least {$g['min']} {$g['name']} for {$item->name}.",
                ]);
            }
            if ((int) ($g['max'] ?? 0) > 0 && $n > (int) $g['max']) {
                throw ValidationException::withMessages([
                    'items' => "Choose up to {$g['max']} {$g['name']} for {$item->name}.",
                ]);
            }

            foreach ($inGroup as $o) {
                $lines[] = ['group' => $g['name'], 'name' => $o['name'], 'price' => (float) $o['price']];
                $delta  += (float) $o['price'];
            }
        }

        if ($known < count($picked)) {
            throw ValidationException::withMessages([
                'items' => "Some options for {$item->name} were changed on the menu. Pick them again.",
            ]);
        }

        return ['lines' => $lines, 'delta' => round($delta, 2)];
    }

    private function id(mixed $id): string
    {
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $id);

        return $id !== '' ? substr($id, 0, 36) : (string) Str::uuid();
    }
}
