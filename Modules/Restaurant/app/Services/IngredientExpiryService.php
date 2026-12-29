<?php

namespace Modules\Restaurant\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Developers\Support\BusinessEvent;
use Modules\Pos\Http\Middleware\PosIdempotency;
use Modules\Pos\Services\PosNotificationService;
use Modules\Restaurant\Models\Ingredient;
use Modules\Restaurant\Models\IngredientBatch;
use Modules\Restaurant\Models\StockTransaction;

/**
 * Expiry dates of ingredient stock.
 *
 * restaurant_ingredients.quantity stays the stock. A batch says how much of it
 * expires on which day; what no batch covers has no date. So the batches together
 * are never more than the quantity. IngredientStockService and StockCountService
 * change the quantity first, then tell this class, in the same transaction.
 */
class IngredientExpiryService
{
    /** A warning this many days before the last day. */
    public const WARN_DAYS = 2;

    public function __construct(private readonly OutsourceStockService $days) {}

    // ── Dates ───────────────────────────────────────────────────────────────

    /** The restaurant's date right now; its day ends at 5 AM. */
    public function today(Business $business): string
    {
        return $this->days->today($business);
    }

    /** The last day by the ingredient's own setting. Null: no setting, or that day is already over. */
    public function defaultDay(Ingredient $ingredient, ?string $receivedOn = null): ?string
    {
        if ($ingredient->expiry_days === null) {
            return null;
        }
        $today = $this->today($ingredient->business);
        $day   = CarbonImmutable::parse($receivedOn ?? $today)->addDays((int) $ingredient->expiry_days)->toDateString();

        return $day < $today ? null : $day;
    }

    /** Stock that comes in must still be good. Saved offline and sent later: it was, then. */
    public function checkDay(Ingredient $ingredient, ?string $day, string $field = 'expires_on'): void
    {
        if ($day !== null && $day < $this->today($ingredient->business) && ! request()->hasHeader(PosIdempotency::HEADER)) {
            throw ValidationException::withMessages([$field => "{$ingredient->name} is already expired. Check the date."]);
        }
    }

    // ── Stock going in and out. The quantity has changed already ────────────

    public function receive(Ingredient $ingredient, float $quantity, ?string $expiresOn, ?string $receivedOn = null, ?int $grnItemId = null): void
    {
        if ($expiresOn === null || $quantity <= 0) {
            return;
        }
        IngredientBatch::create([
            'business_id'        => $ingredient->business_id,
            'ingredient_id'      => $ingredient->id,
            'grn_item_id'        => $grnItemId,
            'quantity_received'  => $quantity,
            'quantity_remaining' => $quantity,
            'received_on'        => $receivedOn ?? $this->today($ingredient->business),
            'expires_on'         => $expiresOn,
        ]);
        $this->trim($ingredient);
    }

    /** Stock went up or down without a delivery: cooking, waste, a cancelled order, a count. */
    public function changed(Ingredient $ingredient, float $change): void
    {
        $change < 0 ? $this->take($ingredient, -$change) : $this->putBack($ingredient, $change);
    }

    /**
     * First to expire first, then stock without a date. Expired food that is about
     * to go to Wastage by itself comes last: nobody cooks with it.
     */
    private function take(Ingredient $ingredient, float $quantity): void
    {
        $batches = $this->open($ingredient)->lockForUpdate()->get();
        if ($quantity <= 0 || $batches->isEmpty()) {
            return;
        }

        $undated = max(0.0, round((float) $ingredient->quantity + $quantity - $batches->sum('quantity_remaining'), 3));
        $today   = $ingredient->auto_waste_expired ? $this->today($ingredient->business) : '';
        [$gone, $good] = $batches->partition(fn (IngredientBatch $b) => $b->expires_on->toDateString() < $today);

        $left = $this->takeFrom($good, $quantity);
        $this->takeFrom($gone, round($left - $undated, 3));
        $this->trim($ingredient);
    }

    /** Back into the batches it came from: the one used last first. What does not fit has no date. */
    private function putBack(Ingredient $ingredient, float $quantity): void
    {
        if ($quantity <= 0) {
            return;
        }
        $batches = IngredientBatch::where('ingredient_id', $ingredient->id)
            ->whereDate('expires_on', '>=', $this->today($ingredient->business))
            ->whereRaw('quantity_received > quantity_remaining + quantity_expired')
            ->orderByDesc('expires_on')->orderByDesc('id')->lockForUpdate()->get();
        foreach ($batches as $batch) {
            $fits = min($quantity, round($batch->quantity_received - $batch->quantity_expired - $batch->quantity_remaining, 3));
            if ($fits <= 0) {
                break;
            }
            $batch->update(['quantity_remaining' => round($batch->quantity_remaining + $fits, 3)]);
            $quantity = round($quantity - $fits, 3);
        }
        $this->trim($ingredient);
    }

    /** @return float what the batches could not give */
    private function takeFrom(Collection $batches, float $quantity): float
    {
        foreach ($batches as $batch) {
            $take = min($quantity, $batch->quantity_remaining);
            if ($take <= 0) {
                break;
            }
            $batch->update(['quantity_remaining' => round($batch->quantity_remaining - $take, 3)]);
            $quantity = round($quantity - $take, 3);
        }

        return max(0.0, $quantity);
    }

    /** The batches never say more than there is. */
    private function trim(Ingredient $ingredient): void
    {
        $batches = $this->open($ingredient)->lockForUpdate()->get();
        $this->takeFrom($batches, round($batches->sum('quantity_remaining') - max(0.0, (float) $ingredient->quantity), 3));
    }

    private function open(Ingredient $ingredient)
    {
        return IngredientBatch::where('ingredient_id', $ingredient->id)->where('quantity_remaining', '>', 0)->orderBy('expires_on')->orderBy('id');
    }

    // ── Changing dates by hand ──────────────────────────────────────────────

    /**
     * @param  list<array{batch_id: int, expires_on: ?string}>  $dates  null takes the date off
     * @param  ?array{quantity: float, expires_on: string}  $undated  a date for stock that has none
     */
    public function saveDates(Ingredient $ingredient, array $dates, ?array $undated): void
    {
        DB::transaction(function () use ($ingredient, $dates, $undated) {
            $ingredient = Ingredient::whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
            $batches    = $this->open($ingredient)->lockForUpdate()->get()->keyBy('id');
            $free       = round((float) $ingredient->quantity - $batches->sum('quantity_remaining'), 3);

            foreach ($dates as $row) {
                $batch = $batches->get((int) $row['batch_id']);
                if (! $batch) {
                    throw ValidationException::withMessages(['dates' => 'This stock was used in the meantime. Close the window and open it again.']);
                }
                $this->checkDay($ingredient, $row['expires_on']);
                $batch->update($row['expires_on'] !== null
                    ? ['expires_on' => $row['expires_on']]
                    : ['quantity_remaining' => 0, 'quantity_received' => $batch->quantity_expired]);
            }

            if ($undated) {
                $quantity = round((float) $undated['quantity'], 3);
                if ($quantity > $free + 0.0005) {
                    throw ValidationException::withMessages(['undated.quantity' => 'Only ' . $this->num(max(0, $free)) . " {$ingredient->unit} has no date."]);
                }
                $this->checkDay($ingredient, $undated['expires_on']);
                $this->receive($ingredient, $quantity, $undated['expires_on']);
            }
        });
    }

    // ── Expiry ──────────────────────────────────────────────────────────────

    /** Move expired stock to Wastage, where the ingredient has that switched on. Every hour, and before the stock is shown. */
    public function expire(Business $business): void
    {
        $ids = $this->expiredBatches($business, true)->orderBy('b.ingredient_id')->orderBy('b.id')->pluck('b.id');

        $days = [];
        foreach ($ids as $id) {
            if ($move = $this->toWastage($business, (int) $id, true)) {
                $days[IngredientBatch::find($move->reference_id)->expires_on->toDateString()] = true;
            }
        }
        foreach (array_keys($days) as $day) {
            $rows = IngredientBatch::with('ingredient')->where('business_id', $business->id)->whereDate('expires_on', $day)->where('quantity_expired', '>', 0)->get()
                ->groupBy('ingredient_id')->map(fn ($g) => $this->row($g, 'quantity_expired'))->sortBy('name')->values()->all();
            DB::afterCommit(fn () => rescue(fn () => app(PosNotificationService::class)->notifyIngredientsExpired($business, $day, $rows)));
        }
    }

    /** By hand, for an ingredient that is not moved by itself. */
    public function wasteBatch(Business $business, IngredientBatch $batch): void
    {
        if ($batch->expires_on->toDateString() >= $this->today($business)) {
            throw ValidationException::withMessages(['batch' => 'This stock is not expired yet. Use Waste to throw it away.']);
        }
        $this->toWastage($business, (int) $batch->id, false);
    }

    private function toWastage(Business $business, int $batchId, bool $auto): ?StockTransaction
    {
        $move = DB::transaction(function () use ($business, $batchId, $auto) {
            $ingredient = Ingredient::whereKey(IngredientBatch::whereKey($batchId)->value('ingredient_id'))->lockForUpdate()->first();
            $batch      = IngredientBatch::whereKey($batchId)->lockForUpdate()->first();
            if (! $ingredient || ! $batch || ($auto && ! $ingredient->auto_waste_expired)) {
                return null;
            }
            $quantity = min($batch->quantity_remaining, (float) $ingredient->quantity);
            if ($quantity <= 0) {
                return null; // somebody else was first
            }

            $after = round((float) $ingredient->quantity - $quantity, 3);
            $ingredient->update(['quantity' => $after]);
            $batch->update(['quantity_remaining' => 0, 'quantity_expired' => round($batch->quantity_expired + $quantity, 3)]);

            return StockTransaction::forceCreate([
                'ingredient_id'   => $ingredient->id,
                'business_id'     => $ingredient->business_id,
                'type'            => 'waste',
                'quantity_change' => -$quantity,
                'quantity_after'  => $after,
                'reason'          => 'Expired',
                'notes'           => 'Last day was ' . $batch->expires_on->format('j M Y'),
                'unit_cost'       => (float) $ingredient->cost_per_unit,
                'reference_type'  => IngredientBatch::class,
                'reference_id'    => $batch->id,
            ] + ($auto ? ['user_name' => 'System', 'created_at' => $this->days->expiredAt($business, $batch)] : []));
        });

        if ($move) {
            BusinessEvent::fireFor('restaurant.waste.recorded', (int) $business->id, [
                'waste' => [
                    'source'        => 'expired',
                    'ingredient_id' => $move->ingredient_id,
                    'name'          => $move->ingredient->name,
                    'quantity'      => -(float) $move->quantity_change,
                    'unit'          => $move->ingredient->unit,
                    'reason'        => 'Expired',
                    'cost'          => round(-(float) $move->quantity_change * (float) $move->unit_cost, 2),
                    'notes'         => $move->notes,
                ],
            ]);
        }

        return $move;
    }

    private function expiredBatches(Business $business, bool $auto)
    {
        return DB::table('restaurant_ingredient_batches as b')
            ->join('restaurant_ingredients as i', 'i.id', '=', 'b.ingredient_id')
            ->where('b.business_id', $business->id)->where('i.auto_waste_expired', $auto)
            ->where('b.quantity_remaining', '>', 0)->whereDate('b.expires_on', '<', $this->today($business));
    }

    // ── Reading ─────────────────────────────────────────────────────────────

    /** Stock with a date, first to expire first. @return Collection<int, list<array>> by ingredient id */
    public function batches(Business $business): Collection
    {
        return IngredientBatch::with('grnItem.grn')->where('business_id', $business->id)->where('quantity_remaining', '>', 0)
            ->orderBy('expires_on')->orderBy('id')->get()->groupBy('ingredient_id')
            ->map(fn ($g) => $g->map(fn (IngredientBatch $b) => [
                'id'          => (int) $b->id,
                'quantity'    => $b->quantity_remaining,
                'received_on' => $b->received_on->toDateString(),
                'expires_on'  => $b->expires_on->toDateString(),
                'grn_number'  => $b->grnItem?->grn?->grn_number,
            ])->values()->all());
    }

    /**
     * For the notifications: what expires soon, and what is expired but stays in
     * stock because the ingredient is not moved to Wastage by itself.
     *
     * @return array{soon: list<array>, expired: list<array>}
     */
    public function alerts(Business $business): array
    {
        $today   = CarbonImmutable::parse($this->today($business));
        $batches = IngredientBatch::with('ingredient')->where('business_id', $business->id)->where('quantity_remaining', '>', 0)
            ->whereDate('expires_on', '<=', $today->addDays(self::WARN_DAYS)->toDateString())->orderBy('expires_on')->orderBy('id')->get();
        [$expired, $soon] = $batches->partition(fn (IngredientBatch $b) => $b->expires_on->toDateString() < $today->toDateString());

        // Food that only lasts a day or two gets its warning later, not on the day it arrives
        $soon = $soon->filter(function (IngredientBatch $b) use ($today) {
            $early = max(0, min(self::WARN_DAYS, (int) $b->received_on->diffInDays($b->expires_on) - 1));

            return $b->expires_on->copy()->subDays($early)->toDateString() <= $today->toDateString();
        });
        $rows = fn (Collection $c) => $c->groupBy('ingredient_id')->map(fn ($g) => $this->row($g, 'quantity_remaining'))->values()->all();

        return ['soon' => $rows($soon), 'expired' => $rows($expired)];
    }

    /** @return array{ingredient_id: int, name: string, unit: string, quantity: float, last_day: string} */
    private function row(Collection $batches, string $column): array
    {
        $ingredient = $batches->first()->ingredient;

        return [
            'ingredient_id' => (int) $ingredient->id,
            'name'          => $ingredient->name,
            'unit'          => $ingredient->unit,
            'quantity'      => round((float) $batches->sum($column), 3),
            'last_day'      => $batches->min(fn ($b) => $b->expires_on->toDateString()),
        ];
    }

    /** "8" or "2.5" */
    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }
}
