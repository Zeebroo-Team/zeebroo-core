<?php

namespace Modules\Restaurant\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Restaurant\Models\Ingredient;
use Modules\Restaurant\Models\IngredientGrn;
use Modules\Restaurant\Models\IngredientGrnItem;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Models\StockTransaction;

class IngredientStockService
{
    public function __construct(private readonly IngredientExpiryService $expiry) {}

    /** @param string|false|null $expiresOn the last day it can be used; null = no date, false = by the ingredient's setting */
    public function addStock(Ingredient $ingredient, float $qty, string $notes = '', string|false|null $expiresOn = false): void
    {
        $expiresOn = $expiresOn === false ? $this->expiry->defaultDay($ingredient) : $expiresOn;
        $this->expiry->checkDay($ingredient, $expiresOn);

        DB::transaction(function () use ($ingredient, $qty, $notes, $expiresOn) {
            $ingredient->increment('quantity', $qty);
            $ingredient->refresh();
            $this->expiry->receive($ingredient, $qty, $expiresOn);

            StockTransaction::create([
                'ingredient_id'  => $ingredient->id,
                'business_id'    => $ingredient->business_id,
                'type'           => 'purchase',
                'quantity_change' => $qty,
                'quantity_after'  => (float) $ingredient->quantity,
                'notes'          => $notes ?: 'Stock added',
            ]);
        });
    }

    public function addStockFromGrn(Ingredient $ingredient, float $qty, IngredientGrn $grn, ?IngredientGrnItem $line = null): void
    {
        DB::transaction(function () use ($ingredient, $qty, $grn, $line) {
            $ingredient->increment('quantity', $qty);
            $ingredient->refresh();
            $this->expiry->receive($ingredient, $qty, $line?->expires_on?->toDateString(), $grn->received_date->toDateString(), $line?->id);

            StockTransaction::create([
                'ingredient_id'   => $ingredient->id,
                'business_id'     => $ingredient->business_id,
                'type'            => 'purchase',
                'quantity_change' => $qty,
                'quantity_after'  => (float) $ingredient->quantity,
                'notes'           => "GRN #{$grn->grn_number}",
                'reference_type'  => IngredientGrn::class,
                'reference_id'    => $grn->id,
            ]);
        });
    }

    public function adjust(Ingredient $ingredient, float $newQuantity, string $notes = ''): void
    {
        DB::transaction(function () use ($ingredient, $newQuantity, $notes) {
            $diff = $newQuantity - (float) $ingredient->quantity;
            $ingredient->update(['quantity' => $newQuantity]);
            $this->expiry->changed($ingredient, $diff);

            StockTransaction::create([
                'ingredient_id'   => $ingredient->id,
                'business_id'     => $ingredient->business_id,
                'type'            => 'adjustment',
                'quantity_change' => $diff,
                'quantity_after'  => $newQuantity,
                'notes'           => $notes ?: 'Manual adjustment',
            ]);
        });
    }

    /**
     * Food thrown away outside an order. Not more than there is: then the stock
     * number itself is wrong, which is what a stock count is for.
     *
     * $clientRef: made by the till, so the same save sent twice counts once.
     */
    public function recordWaste(Ingredient $ingredient, float $qty, string $notes = '', ?string $reason = null, ?string $clientRef = null): void
    {
        $recorded = DB::transaction(function () use ($ingredient, $qty, $notes, $reason, $clientRef) {
            $ingredient = Ingredient::whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
            if ($clientRef && StockTransaction::where('business_id', $ingredient->business_id)->where('client_ref', $clientRef)->exists()) {
                return;
            }

            $have   = (float) $ingredient->quantity;
            $newQty = round($have - $qty, 3);
            if ($newQty < 0) {
                throw ValidationException::withMessages(['quantity' => 'You only have ' . max(0, $have) . " {$ingredient->unit} of {$ingredient->name} in stock. If that is wrong, do a stock count first."]);
            }
            $ingredient->update(['quantity' => $newQty]);
            $this->expiry->changed($ingredient, -$qty);

            StockTransaction::create([
                'ingredient_id'   => $ingredient->id,
                'business_id'     => $ingredient->business_id,
                'type'            => 'waste',
                'quantity_change' => -$qty,
                'quantity_after'  => $newQty,
                'notes'           => $notes ?: ($reason ?? 'Waste recorded'),
                'reason'          => $reason,
                'unit_cost'       => (float) $ingredient->cost_per_unit,
                'client_ref'      => $clientRef,
            ]);

            return true;
        });

        if ($recorded === true) {
            \Modules\Developers\Support\BusinessEvent::fireFor('restaurant.waste.recorded', (int) $ingredient->business_id, [
                'waste' => [
                    'source'        => 'ingredient',
                    'ingredient_id' => $ingredient->id,
                    'name'          => $ingredient->name,
                    'quantity'      => $qty,
                    'unit'          => $ingredient->unit,
                    'reason'        => $reason,
                    'cost'          => round($qty * (float) $ingredient->cost_per_unit, 2),
                    'notes'         => $notes ?: null,
                ],
            ]);
        }
    }

    /** The order was served (or paid): take what its recipes need out of stock. */
    public function deductForOrder(Order $order): void
    {
        $this->takeForOrder($order, 'deduction', "Order #{$order->order_number}", true);
    }

    /** Cancelled after the kitchen cooked it but before it was served: the ingredients are gone. */
    public function wasteForOrder(Order $order): void
    {
        $this->takeForOrder($order, 'waste', "Order #{$order->order_number} cancelled, food was made", false);
        $this->fireOrderWaste($order, null, 0);
    }

    /**
     * Take an order's ingredients out of stock, one movement per ingredient.
     * Stock stops at 0, so the movement records what was really taken: that is
     * also exactly what a later cancel puts back.
     */
    private function takeForOrder(Order $order, string $type, string $notes, bool $saveCost): void
    {
        DB::transaction(function () use ($order, $type, $notes, $saveCost) {
            $items = $order->items()->with('menuItem.ingredients')->get();
            if ($saveCost) {
                $items->filter(fn (OrderItem $i) => $i->menuItem)->each(fn (OrderItem $i) => $this->saveFoodCost($i, $i->menuItem));
                // A combo costs what its dishes cost (and its own recipe, if it has one)
                foreach ($items->whereNotNull('combo_parent_id')->groupBy('combo_parent_id') as $parentId => $parts) {
                    $known  = $parts->pluck('food_cost')->filter(fn ($c) => $c !== null);
                    $parent = $items->firstWhere('id', (int) $parentId);
                    if ($parent && $known->isNotEmpty()) {
                        $parent->update(['food_cost' => round((float) ($parent->food_cost ?? 0) + $known->sum(fn ($c) => (float) $c), 4)]);
                    }
                }
            }
            $this->take($order, $this->needed($items->map(fn (OrderItem $i) => [$i, (int) $i->quantity])), $type, $notes);
        });
    }

    /**
     * What these dishes need by their recipes, always in the same order, so two
     * orders never wait for each other.
     *
     * @param  iterable<array{0: OrderItem, 1: int}>  $lines
     * @return array<int, float> ingredient id => quantity
     */
    private function needed(iterable $lines): array
    {
        $needed = [];
        foreach ($lines as [$item, $quantity]) {
            foreach ($item->menuItem?->ingredients ?? [] as $ingredient) {
                $needed[$ingredient->id] = ($needed[$ingredient->id] ?? 0) + (float) $ingredient->pivot->quantity_required * $quantity;
            }
        }
        ksort($needed);

        return $needed;
    }

    /** @param array<int, float> $needed */
    private function take(Order $order, array $needed, string $type, string $notes): void
    {
        foreach ($needed as $id => $qty) {
            $qty = round($qty, 3);
            if ($qty <= 0) {
                continue;
            }

            $ingredient = Ingredient::whereKey($id)->lockForUpdate()->firstOrFail();
            $taken      = min($qty, max(0, (float) $ingredient->quantity));
            $short      = round($qty - $taken, 3);

            $this->moveForOrder($ingredient, $order, $type, -$taken, $notes . ($short > 0 ? " (short by {$short})" : ''));
        }
    }

    /** A dish was taken off an order that is not served yet, but it was already cooked. */
    public function wasteForItem(Order $order, OrderItem $item, int $quantity): void
    {
        DB::transaction(fn () => $this->take(
            $order, $this->needed([[$item, $quantity]]), 'waste',
            "Order #{$order->order_number}: {$quantity} x {$item->name} removed, food was made",
        ));
        $this->fireOrderWaste($order, $item, $quantity);
    }

    /**
     * A dish was taken off a served order. Call before the line changes: the dish
     * gets back its share of what the order really took. Made food goes straight
     * out again as waste.
     */
    public function restoreForItem(Order $order, OrderItem $item, int $quantity, bool $asWaste): void
    {
        DB::transaction(function () use ($order, $item, $quantity, $asWaste) {
            $needed = $this->needed([[$item, $quantity]]);
            $all    = $this->needed($order->items()->with('menuItem.ingredients')->get()->map(fn (OrderItem $i) => [$i, (int) $i->quantity]));
            $taken  = $this->takenByOrder($order);

            foreach ($needed as $id => $qty) {
                $share = $qty > 0 ? round(($taken[$id] ?? 0) * min(1, $qty / max($all[$id] ?? 0, $qty)), 3) : 0;
                $this->giveBack($order, $id, $share, $asWaste, "{$quantity} x {$item->name} removed");
            }
        });
    }

    /** @return array<int, float> what a served order still holds: taken when served, less what was put back since */
    private function takenByOrder(Order $order): array
    {
        return StockTransaction::where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->whereIn('type', ['deduction', 'adjustment'])
            ->orderBy('ingredient_id')
            ->get()
            ->groupBy('ingredient_id')
            ->map(fn ($moves) => round(-$moves->sum(fn ($m) => (float) $m->quantity_change), 3))
            ->all();
    }

    private function giveBack(Order $order, int $ingredientId, float $qty, bool $asWaste, string $what): void
    {
        $ingredient = $qty > 0 ? Ingredient::whereKey($ingredientId)->lockForUpdate()->first() : null;
        if (! $ingredient) {
            return;
        }

        // Straight out again as waste: the expiry dates of what is left do not change
        $this->moveForOrder($ingredient, $order, 'adjustment', $qty, "Restored - order #{$order->order_number}: {$what}", ! $asWaste);
        if ($asWaste) {
            $this->moveForOrder($ingredient, $order, 'waste', -$qty, "Order #{$order->order_number}: {$what}, food was made", false);
        }
    }

    private function moveForOrder(Ingredient $ingredient, Order $order, string $type, float $change, string $notes, bool $dates = true): void
    {
        $newQty = round((float) $ingredient->quantity + $change, 3);
        $ingredient->update(['quantity' => $newQty]);
        if ($dates) {
            $this->expiry->changed($ingredient, $change);
        }

        StockTransaction::create([
            'ingredient_id'   => $ingredient->id,
            'business_id'     => $ingredient->business_id,
            'type'            => $type,
            'quantity_change' => $change,
            'quantity_after'  => $newQty,
            'notes'           => $notes,
            'reference_type'  => Order::class,
            'reference_id'    => $order->id,
        ] + ($type === 'waste' ? ['unit_cost' => (float) $ingredient->cost_per_unit] : []));
    }

    /** Freeze what this line cost to make at today's ingredient prices, for the reports. */
    private function saveFoodCost(OrderItem $item, MenuItem $menuItem): void
    {
        $plateCost = $menuItem->ingredients->sum(
            fn (Ingredient $i) => (float) $i->pivot->quantity_required * (float) $i->cost_per_unit
        );

        // An outsourced dish costs what its GRN said, and a recipe on top (a sauce) if it has one
        $cost = $plateCost * $item->quantity + (float) OutsourceStockService::lineCost($item);

        // No recipe, or no ingredient prices yet: leave it unknown rather than free
        if ($cost > 0) {
            $item->update(['food_cost' => round($cost, 4)]);
        }
    }

    /**
     * A served order was cancelled: put back what it took. When the food was
     * made ($asWaste) the same amount goes straight out again as waste, so the
     * reports count it as wasted, not as used.
     */
    public function restoreForOrder(Order $order, bool $asWaste = false): void
    {
        DB::transaction(function () use ($order, $asWaste) {
            foreach ($this->takenByOrder($order) as $ingredientId => $qty) {
                $this->giveBack($order, $ingredientId, $qty, $asWaste, 'cancelled');
            }
        });
    }

    /** restaurant.waste.recorded for food that was made and then thrown away. */
    private function fireOrderWaste(Order $order, ?OrderItem $item, int $quantity): void
    {
        \Modules\Developers\Support\BusinessEvent::fireFor('restaurant.waste.recorded', (int) $order->business_id, [
            'waste' => [
                'source'       => $item ? 'order_item' : 'order',
                'order_id'     => $order->id,
                'order_number' => $order->order_number,
                'menu_item_id' => $item?->menu_item_id,
                'name'         => $item?->name,
                'quantity'     => $item ? $quantity : null,
                'reason'       => $item ? 'Dish removed after it was made' : 'Order cancelled after the food was made',
            ],
        ]);
    }
}
