<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Facades\DB;
use Modules\Business\Models\Business;
use Modules\Restaurant\Models\Ingredient;
use Modules\Restaurant\Models\IngredientBatch;
use Modules\Restaurant\Models\StockCount;
use Modules\Restaurant\Models\StockTransaction;

/**
 * Corrects ingredient stock to what somebody really counted.
 *
 * Counting takes time and the restaurant keeps selling, so each number is
 * compared with what the system said at the moment it was typed. What was used
 * or bought after that stays as it is.
 */
class StockCountService
{
    public function __construct(private readonly IngredientExpiryService $expiry) {}

    /**
     * @param  list<array{ingredient_id: int, counted: float|string, seconds_ago: int}>  $lines  validated
     */
    public function save(Business $business, string $clientRef, array $lines, ?string $notes, ?string $userName): StockCount
    {
        return DB::transaction(function () use ($business, $clientRef, $lines, $notes, $userName) {
            // The same count sent again (the answer got lost): already saved
            $saved = StockCount::where('business_id', $business->id)->where('client_ref', $clientRef)->first();
            if ($saved) {
                return $saved->load('items');
            }

            $count = StockCount::create([
                'business_id' => $business->id, 'client_ref' => $clientRef, 'notes' => $notes, 'user_name' => $userName,
            ]);
            $byId = collect($lines)->keyBy('ingredient_id');
            // Always locked in the same order, so two saves can't block each other
            $ingredients = Ingredient::where('business_id', $business->id)->whereIn('id', $byId->keys())
                ->orderBy('id')->lockForUpdate()->get();

            foreach ($ingredients as $ingredient) {
                $line     = $byId[$ingredient->id];
                $now      = (float) $ingredient->quantity;
                $expected = round($now - $this->changedSince($ingredient, (int) $line['seconds_ago']), 3);
                $counted  = round((float) $line['counted'], 3);

                $count->items()->create([
                    'ingredient_id' => $ingredient->id, 'name' => $ingredient->name, 'unit' => $ingredient->unit,
                    'expected' => $expected, 'counted' => $counted, 'unit_cost' => (float) $ingredient->cost_per_unit,
                ]);

                $new    = max(0, round($now + $counted - $expected, 3));
                $change = round($new - $now, 3);
                if ($change == 0) {
                    continue;
                }
                $ingredient->update(['quantity' => $new]);
                $this->expiry->changed($ingredient, $change);
                StockTransaction::create([
                    'ingredient_id'   => $ingredient->id,
                    'business_id'     => $business->id,
                    'type'            => 'adjustment',
                    'quantity_change' => $change,
                    'quantity_after'  => $new,
                    'notes'           => 'Counted ' . $counted . ' ' . $ingredient->unit . ', the system had ' . $expected,
                    'user_name'       => $userName,
                    'unit_cost'       => (float) $ingredient->cost_per_unit,
                    'reference_type'  => StockCount::class,
                    'reference_id'    => $count->id,
                ]);
            }

            return $count->load('items');
        });
    }

    /**
     * Sales, purchases and waste since the number was typed. Other counts are left
     * out: they corrected the past, so they belong in what the system "had".
     */
    private function changedSince(Ingredient $ingredient, int $secondsAgo): float
    {
        return (float) StockTransaction::where('ingredient_id', $ingredient->id)
            // Expired stock is written down at the end of its last day: updated_at says when it really went
            ->where(fn ($q) => $q->where('created_at', '>', now()->subSeconds($secondsAgo))
                ->orWhere(fn ($e) => $e->where('reference_type', IngredientBatch::class)->where('updated_at', '>', now()->subSeconds($secondsAgo))))
            ->where(fn ($q) => $q->whereNull('reference_type')->orWhere('reference_type', '!=', StockCount::class))
            ->sum('quantity_change');
    }

    /** @return array<string, mixed> */
    public function summary(StockCount $count): array
    {
        $values = $count->items->map->value();

        return [
            'id'            => (int) $count->id,
            'counted'       => $count->items->count(),
            'different'     => $count->items->filter(fn ($i) => $i->difference() != 0)->count(),
            'missing_value' => round(-$values->filter(fn ($v) => $v < 0)->sum(), 2),
            'extra_value'   => round($values->filter(fn ($v) => $v > 0)->sum(), 2),
        ];
    }
}
