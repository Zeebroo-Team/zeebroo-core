<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Restaurant\Models\MenuItem;

/**
 * Combos / set meals: a dish made of groups, one dish picked from each, e.g.
 * "Main: Kottu or Fried Rice", "Drink: Tea or Coke (+50)". A group with one
 * dish is a fixed part. The combo has the price; a choice can add to it.
 */
class MenuComboService
{
    public const MAX_GROUPS  = 10;
    public const MAX_CHOICES = 30;

    /**
     * Clean what the menu editor saves: only this business's dishes, never the
     * combo itself or another combo, each dish once per group.
     *
     * @param  array<int, mixed>  $groups  [{id?, name, choices: [{menu_item_id, price}]}]
     * @return list<array{id: string, name: string, choices: list<array{menu_item_id: int, price: float}>}>
     */
    public function sanitize(Business $business, MenuItem $combo, array $groups): array
    {
        $ids = collect($groups)->flatMap(fn ($g) => is_array($g) ? (array) ($g['choices'] ?? []) : [])
            ->map(fn ($c) => (int) (is_array($c) ? ($c['menu_item_id'] ?? 0) : 0))
            ->filter()->unique()->values()->all();
        $dishes = MenuItem::where('business_id', $business->id)
            ->whereIn('id', $ids)
            ->whereKeyNot($combo->getKey())
            ->get()
            ->reject(fn (MenuItem $m) => $m->isCombo())
            ->keyBy('id');

        $out = [];
        foreach (array_slice($groups, 0, self::MAX_GROUPS) as $g) {
            if (! is_array($g)) {
                continue;
            }
            $name    = trim(mb_substr((string) ($g['name'] ?? ''), 0, 60));
            $choices = [];
            foreach (array_slice((array) ($g['choices'] ?? []), 0, self::MAX_CHOICES) as $c) {
                $id = (int) (is_array($c) ? ($c['menu_item_id'] ?? 0) : 0);
                if (! $dishes->has($id) || isset($choices[$id])) {
                    continue;
                }
                $choices[$id] = [
                    'menu_item_id' => $id,
                    'price'        => round(max(0, min(9999999, (float) ($c['price'] ?? 0))), 2),
                ];
            }
            if ($choices === []) {
                continue;
            }
            $out[] = [
                'id'      => $this->id($g['id'] ?? null),
                // A fixed part needs no name: the dish says it
                'name'    => $name !== '' ? $name : $dishes[array_key_first($choices)]->name,
                'choices' => array_values($choices),
            ];
        }

        return $out;
    }

    /**
     * For the till: each choice with the dish's name.
     *
     * @return list<array{id: string, name: string, choices: list<array{menu_item_id: int, name: string, price: float}>}>
     */
    public function forTill(MenuItem $combo, Collection $dishesById): array
    {
        $out = [];
        foreach ($combo->combo_groups ?? [] as $g) {
            $choices = [];
            foreach ($g['choices'] ?? [] as $c) {
                $dish = $dishesById->get((int) $c['menu_item_id']);
                if ($dish) {
                    $choices[] = ['menu_item_id' => (int) $dish->id, 'name' => $dish->name, 'price' => (float) $c['price']];
                }
            }
            if ($choices !== []) {
                $out[] = ['id' => (string) $g['id'], 'name' => (string) $g['name'], 'choices' => $choices];
            }
        }

        return $out;
    }

    /** @return list<int> every dish a combo can hold */
    public function dishIds(iterable $combos): array
    {
        $ids = [];
        foreach ($combos as $combo) {
            foreach ($combo->combo_groups ?? [] as $g) {
                foreach ($g['choices'] ?? [] as $c) {
                    $ids[(int) $c['menu_item_id']] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * Check what the till picked: one dish from every group. A group with one
     * dish needs no pick.
     *
     * @param  list<array{group_id?: string, menu_item_id?: int}>  $picks
     * @return array{dishes: list<array{group: string, menu_item: MenuItem, price: float}>, delta: float}
     */
    public function resolve(MenuItem $combo, array $picks): array
    {
        $byGroup = [];
        foreach ($picks as $p) {
            if (is_array($p) && isset($p['group_id'])) {
                $byGroup[(string) $p['group_id']] = (int) ($p['menu_item_id'] ?? 0);
            }
        }
        $dishes = MenuItem::where('business_id', $combo->business_id)
            ->whereIn('id', $this->dishIds([$combo]))->get()->keyBy('id');
        $groups = $this->forTill($combo, $dishes);

        $out   = [];
        $delta = 0.0;
        foreach ($groups as $g) {
            $pick   = $byGroup[$g['id']] ?? (count($g['choices']) === 1 ? $g['choices'][0]['menu_item_id'] : null);
            $choice = collect($g['choices'])->firstWhere('menu_item_id', $pick);
            if ($pick === null) {
                throw ValidationException::withMessages(['items' => "Choose a {$g['name']} for {$combo->name}."]);
            }
            if (! $choice) {
                throw ValidationException::withMessages(['items' => "The choices for {$combo->name} were changed on the menu. Pick them again."]);
            }
            $out[]  = ['group' => $g['name'], 'menu_item' => $dishes[$pick], 'price' => (float) $choice['price']];
            $delta += (float) $choice['price'];
        }
        if ($out === []) {
            throw ValidationException::withMessages(['items' => "{$combo->name} has no dishes in it yet."]);
        }

        return ['dishes' => $out, 'delta' => round($delta, 2)];
    }

    private function id(mixed $id): string
    {
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $id);

        return $id !== '' ? substr($id, 0, 36) : (string) Str::uuid();
    }
}
