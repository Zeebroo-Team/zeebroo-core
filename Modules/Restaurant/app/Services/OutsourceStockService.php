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
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Models\GoodsReceiveNoteItem;
use Modules\Restaurant\Models\IngredientBatch;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Models\OutsourceBatch;
use Modules\Restaurant\Models\OutsourceMove;

/**
 * Stock of outsourced dishes: food bought ready made (rolls, cakes), received on
 * a GRN and sold batch by batch, first to expire first.
 *
 * restaurant_menu_items.outsource_stock is what is left. It goes below 0 when
 * dishes are sold before their GRN is entered; every batch is empty then, and the
 * next GRN pays that back first. Otherwise it is the sum of the batches.
 */
class OutsourceStockService
{
    /** A restaurant's day ends at 5 AM, like "sold out today": a late night still sells today's food. */
    public const DAY_ENDS_AT = 5;

    /** The till's timezone, for a business that has none set. */
    public const KEY_TIMEZONE = 'restaurant.till_timezone';

    // ── Selling ─────────────────────────────────────────────────────────────

    /**
     * Take a sold dish out of stock. Call inside the order's transaction.
     *
     * @return array the order line's fields, [] for a dish cooked here
     */
    public function sell(Order $order, MenuItem $menuItem, int $quantity): array
    {
        if (! $menuItem->is_outsourced || $menuItem->isCombo()) {
            return [];
        }

        $fields = $menuItem->skipsKitchen() ? ['no_kitchen' => true, 'status' => 'served'] : [];
        if (! $menuItem->tracksOutsourcedStock()) {
            return $fields + ($menuItem->outsource_cost > 0 ? ['food_cost' => round((float) $menuItem->outsource_cost * $quantity, 4)] : []);
        }

        $this->expire($order->business, (int) $menuItem->id);
        $item  = $this->lock((int) $menuItem->id);
        $taken = $this->takeFromBatches($item, (float) $quantity);
        $short = round($quantity - array_sum(array_column($taken, 'quantity')), 3);

        // An order made offline is sent later: the food is already with the customer
        if ($short > 0 && ! $item->outsource_oversell && ! request()->hasHeader(PosIdempotency::HEADER)) {
            $left = $this->num(max(0, (float) $item->outsource_stock));
            throw ValidationException::withMessages(['items' => $left === '0' ? "{$item->name} is out of stock." : "Only {$left} x {$item->name} left in stock."]);
        }
        if ($short > 0) {
            $taken[] = ['batch_id' => null, 'quantity' => $short, 'unit_cost' => $item->outsource_cost === null ? null : (float) $item->outsource_cost];
        }

        $this->move($item, 'sale', -$quantity, ['order_id' => $order->id, 'unit_cost' => $this->averageCost($taken), 'notes' => "Order #{$order->order_number}"]);
        $cost = $this->costOf($taken);

        return $fields + ['outsource_batches' => $taken] + ($cost > 0 ? ['food_cost' => round($cost, 4)] : []);
    }

    /** What the outsourced part of a line cost, or null when it has none or it is not known. */
    public static function lineCost(OrderItem $line): ?float
    {
        if (! empty($line->outsource_batches)) {
            return self::costOf($line->outsource_batches) ?: null;
        }

        $item = $line->menuItem;

        return $item && $item->is_outsourced && ! $item->isCombo() && $item->outsource_cost > 0
            ? (float) $item->outsource_cost * $line->quantity
            : null;
    }

    /**
     * A line, or some of it, came off an order: its stock goes back, or to
     * Wastage when the food was thrown away.
     *
     * @return ?array the batches the rest of the line still uses
     */
    public function giveBack(Order $order, OrderItem $line, int $quantity, bool $wasted, string $what): ?array
    {
        $rows = $line->outsource_batches;
        if (empty($rows)) {
            return $rows;
        }

        // What was taken last goes back first
        $left = (float) $quantity;
        $kept = $back = [];
        foreach (array_reverse($rows) as $row) {
            $take = min($left, (float) $row['quantity']);
            $left = round($left - $take, 3);
            if ($take > 0) {
                $back[] = ['quantity' => $take] + $row;
            }
            if ($row['quantity'] - $take > 0.0005) {
                array_unshift($kept, ['quantity' => round($row['quantity'] - $take, 3)] + $row);
            }
        }

        $item = $line->menu_item_id ? $this->lock((int) $line->menu_item_id) : null;
        if (! $item || $back === []) {
            return $kept;
        }

        $sum    = round(array_sum(array_column($back, 'quantity')), 3);
        $common = ['order_id' => $order->id, 'unit_cost' => $this->averageCost($back)];
        if (! $wasted) {
            $this->putBack($item, $back);
        }
        $this->move($item, 'restore', $sum, $common + ['notes' => "Restored - order #{$order->order_number}: {$what}"]);
        if ($wasted) {
            // Same words as the ingredients' waste, so Wastage shows one entry for both
            $this->move($item, 'waste', -$sum, $common + ['notes' => $what === 'cancelled'
                ? "Order #{$order->order_number} cancelled, food was made"
                : "Order #{$order->order_number}: {$what}, food was made"]);
        }

        return $kept;
    }

    // ── Receiving and returning ─────────────────────────────────────────────

    /** The GRN counts now (saved, or approved): its dishes come into stock. */
    public function receive(GoodsReceiveNote $grn): void
    {
        foreach ($grn->items()->whereNotNull('menu_item_id')->orderBy('menu_item_id')->orderBy('id')->get() as $line) {
            $item = $this->lock((int) $line->menu_item_id);
            if (! $item) {
                continue;
            }

            $cost = (float) $line->unit_cost;
            $item->update(['outsource_cost' => $cost]);
            if (! $item->tracksOutsourcedStock()) {
                continue;
            }

            $quantity = (float) $line->quantity_received;
            $owed     = min($quantity, max(0.0, -(float) $item->outsource_stock)); // sold before this GRN was entered
            $batch    = OutsourceBatch::create([
                'business_id'        => $item->business_id,
                'menu_item_id'       => $item->id,
                'grn_item_id'        => $line->id,
                'quantity_received'  => $quantity,
                'quantity_remaining' => round($quantity - $owed, 3),
                'unit_cost'          => $cost,
                'received_on'        => $grn->received_date->toDateString(),
                'expires_on'         => $line->expires_on?->toDateString(),
            ]);
            $this->move($item, 'grn', $quantity, ['batch_id' => $batch->id, 'grn_id' => $grn->id, 'unit_cost' => $cost, 'notes' => $grn->grn_number]);
        }
    }

    /** How much of a GRN line can still go back: what is left, and what expired unsold. */
    public function returnable(GoodsReceiveNoteItem $line, ?OutsourceBatch $batch): float
    {
        $notBack = max(0.0, round((float) $line->quantity_received - (float) $line->quantity_returned, 3));

        // No batch: the dish's stock is not counted, so only the GRN limits it
        return $batch ? min($notBack, round($batch->quantity_remaining + $batch->quantity_expired, 3)) : $notBack;
    }

    /** Sent back to the supplier. Food that already expired is no longer waste then: it was not paid for. */
    public function takeForReturn(GoodsReceiveNote $grn, GoodsReceiveNoteItem $line, float $quantity): void
    {
        $item  = $this->lock((int) $line->menu_item_id);
        $batch = OutsourceBatch::where('grn_item_id', $line->id)->lockForUpdate()->first();
        $most  = $this->returnable($line, $batch);
        if ($quantity > $most + 0.0005) {
            throw ValidationException::withMessages(['items' => "Only {$this->num($most)} x {$line->item_name} can be returned."]);
        }
        if (! $batch || ! $item) {
            return;
        }

        $common  = ['batch_id' => $batch->id, 'grn_id' => $grn->id, 'unit_cost' => $batch->unit_cost, 'notes' => "Returned to supplier - {$grn->grn_number}"];
        $fresh   = min($quantity, $batch->quantity_remaining);
        $expired = round($quantity - $fresh, 3);
        if ($expired > 0) {
            $this->undoExpired($batch, $expired);
            $this->move($item, 'restore', $expired, $common);
        }
        $batch->update([
            'quantity_remaining' => round($batch->quantity_remaining - $fresh, 3),
            'quantity_expired'   => round($batch->quantity_expired - $expired, 3),
        ]);
        $this->move($item, 'return', -$quantity, $common);
    }

    // ── Wastage and expiry ──────────────────────────────────────────────────

    /** Thrown away outside an order. $clientRef: the same save sent twice counts once. */
    public function recordWaste(MenuItem $menuItem, float $quantity, ?string $reason, string $notes = '', ?string $clientRef = null): void
    {
        $this->expire($menuItem->business, (int) $menuItem->id);

        $move = DB::transaction(function () use ($menuItem, $quantity, $reason, $notes, $clientRef) {
            $item = $this->lock((int) $menuItem->id);
            if ($clientRef && OutsourceMove::where('business_id', $item->business_id)->where('client_ref', $clientRef)->exists()) {
                return null;
            }
            $have = max(0.0, (float) $item->outsource_stock);
            if (! $item->tracksOutsourcedStock() || $quantity > $have + 0.0005) {
                throw ValidationException::withMessages(['quantity' => "You only have {$this->num($have)} x {$item->name} in stock. If that is wrong, add an Outsource GRN first."]);
            }
            $taken = $this->takeFromBatches($item, $quantity);

            return $this->move($item, 'waste', -$quantity, [
                'unit_cost' => $this->averageCost($taken), 'reason' => $reason, 'notes' => $notes ?: ($reason ?? 'Waste recorded'), 'client_ref' => $clientRef,
            ]);
        });

        if ($move) {
            $this->fireWaste($move, 'outsourced_item');
        }
    }

    /**
     * Move batches past their last day to Wastage. Runs every hour, and before
     * anything that reads the stock, so it is right even without the scheduler.
     */
    public function expire(Business $business, ?int $menuItemId = null): void
    {
        $today = $this->today($business);
        $ids   = OutsourceBatch::query()
            ->where('business_id', $business->id)
            ->when($menuItemId, fn ($q) => $q->where('menu_item_id', $menuItemId))
            ->where('quantity_remaining', '>', 0)
            ->whereNotNull('expires_on')->whereDate('expires_on', '<', $today)
            ->orderBy('menu_item_id')->orderBy('id')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        $days = [];
        foreach ($ids as $id) {
            $move = DB::transaction(function () use ($business, $id) {
                $itemId = OutsourceBatch::whereKey($id)->value('menu_item_id');
                $item   = $itemId ? $this->lock((int) $itemId) : null;
                $batch  = OutsourceBatch::whereKey($id)->lockForUpdate()->first();
                if (! $item || ! $batch || $batch->quantity_remaining <= 0 || ! $item->tracksOutsourcedStock()) {
                    return null;
                }

                $quantity = $batch->quantity_remaining;
                $batch->update(['quantity_remaining' => 0, 'quantity_expired' => round($batch->quantity_expired + $quantity, 3)]);

                return $this->move($item, 'expired', -$quantity, [
                    'batch_id'   => $batch->id,
                    'unit_cost'  => $batch->unit_cost,
                    'reason'     => 'Expired',
                    'notes'      => 'Last day was ' . $batch->expires_on->format('j M Y'),
                    'user_name'  => 'System',
                    'created_at' => $this->expiredAt($business, $batch),
                ]);
            });
            if ($move) {
                $days[OutsourceBatch::whereKey($id)->first()->expires_on->toDateString()] = true;
                $this->fireWaste($move, 'expired');
            }
        }

        foreach (array_keys($days) as $day) {
            $rows = $this->expiredOn($business, $day);
            DB::afterCommit(fn () => rescue(fn () => app(PosNotificationService::class)->notifyOutsourceExpired($business, $day, $rows)));
        }
    }

    /** Stock is not counted any more (switch turned off): what is left must not expire later on. */
    public function settingsChanged(MenuItem $menuItem): void
    {
        if ($menuItem->tracksOutsourcedStock()) {
            return;
        }
        DB::transaction(function () use ($menuItem) {
            $item = $this->lock((int) $menuItem->id);
            OutsourceBatch::where('menu_item_id', $item->id)->where('quantity_remaining', '>', 0)->update(['quantity_remaining' => 0]);
            if ((float) $item->outsource_stock != 0.0) {
                $this->move($item, 'reset', -(float) $item->outsource_stock, ['notes' => 'Stock is no longer counted']);
            }
        });
        $menuItem->refresh();
    }

    // ── Reading ─────────────────────────────────────────────────────────────

    /** The restaurant's date right now; its day ends at 5 AM. */
    public function today(Business $business): string
    {
        return CarbonImmutable::now($this->timezone($business))->subHours(self::DAY_ENDS_AT)->toDateString();
    }

    public function timezone(Business $business): string
    {
        return app(RestaurantReportService::class)->timezone($business, $business->getSetting(self::KEY_TIMEZONE, null));
    }

    /** Stock left per dish, for the till. @return array<int, float> */
    public function levels(Business $business): array
    {
        if (! MenuItem::where('business_id', $business->id)->outsourcedStock()->exists()) {
            return [];
        }
        $this->expire($business);

        return MenuItem::where('business_id', $business->id)->outsourcedStock()
            ->pluck('outsource_stock', 'id')->map(fn ($q) => (float) $q)->all();
    }

    /** Batches with something left, first to expire first. @return Collection<int, Collection<int, OutsourceBatch>> by menu item id */
    public function openBatches(Business $business): Collection
    {
        return $this->inSellingOrder(OutsourceBatch::where('business_id', $business->id)->where('quantity_remaining', '>', 0))
            ->get()->groupBy('menu_item_id');
    }

    /** @return list<array{menu_item_id: int, name: string, quantity: float}> what expired after this last day */
    private function expiredOn(Business $business, string $day): array
    {
        return OutsourceBatch::query()
            ->join('restaurant_menu_items as m', 'm.id', '=', 'restaurant_outsource_batches.menu_item_id')
            ->where('restaurant_outsource_batches.business_id', $business->id)
            ->whereDate('expires_on', $day)->where('quantity_expired', '>', 0)
            ->groupBy('m.id', 'm.name')->orderBy('m.name')
            ->selectRaw('m.id as item_id, m.name as item_name, SUM(quantity_expired) as total')
            ->toBase()->get()
            ->map(fn ($r) => ['menu_item_id' => (int) $r->item_id, 'name' => $r->item_name, 'quantity' => round((float) $r->total, 3)])
            ->all();
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    private function lock(int $menuItemId): ?MenuItem
    {
        return MenuItem::whereKey($menuItemId)->lockForUpdate()->first();
    }

    private function inSellingOrder($query)
    {
        return $query->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')->orderBy('expires_on')->orderBy('id');
    }

    /** @return list<array{batch_id: int, quantity: float, unit_cost: ?float}> less than asked when the batches run out */
    private function takeFromBatches(MenuItem $item, float $quantity): array
    {
        $out = [];
        foreach ($this->inSellingOrder(OutsourceBatch::where('menu_item_id', $item->id)->where('quantity_remaining', '>', 0))->lockForUpdate()->get() as $batch) {
            $take = min($quantity, $batch->quantity_remaining);
            if ($take <= 0) {
                break;
            }
            $batch->update(['quantity_remaining' => round($batch->quantity_remaining - $take, 3)]);
            $quantity = round($quantity - $take, 3);
            $out[]    = ['batch_id' => (int) $batch->id, 'quantity' => $take, 'unit_cost' => $batch->unit_cost];
        }

        return $out;
    }

    /** Back into the batches it came from. While stock is below 0 it only makes up for that. */
    private function putBack(MenuItem $item, array $rows): void
    {
        $debt = max(0.0, -(float) $item->outsource_stock);
        foreach ($rows as $row) {
            $absorbed = min($debt, (float) $row['quantity']);
            $debt     = round($debt - $absorbed, 3);
            $left     = round($row['quantity'] - $absorbed, 3);
            if ($left <= 0) {
                continue;
            }
            $batch = ($row['batch_id'] ? OutsourceBatch::whereKey($row['batch_id'])->lockForUpdate()->first() : null)
                // Sold before any GRN was entered: it belongs to the newest one
                ?? OutsourceBatch::where('menu_item_id', $item->id)->latest('id')->lockForUpdate()->first();
            if ($batch) {
                $batch->update(['quantity_remaining' => round($batch->quantity_remaining + $left, 3)]);
            } else {
                OutsourceBatch::create([
                    'business_id' => $item->business_id, 'menu_item_id' => $item->id, 'quantity_received' => $left, 'quantity_remaining' => $left,
                    'unit_cost' => $item->outsource_cost, 'received_on' => $this->today($item->business),
                ]);
            }
        }
    }

    /** Change the stock number and write it down. $item must be locked. */
    private function move(MenuItem $item, string $type, float $change, array $with): OutsourceMove
    {
        $after = round((float) $item->outsource_stock + $change, 3);
        $item->forceFill(['outsource_stock' => $after])->save();

        return OutsourceMove::create($with + [
            'business_id'     => $item->business_id,
            'menu_item_id'    => $item->id,
            'item_name'       => $item->name,
            'type'            => $type,
            'quantity_change' => $change,
            'quantity_after'  => $after,
            'user_name'       => auth()->user()?->name,
        ]);
    }

    /** Take $quantity off what this batch put in Wastage when it expired. */
    private function undoExpired(OutsourceBatch $batch, float $quantity): void
    {
        foreach (OutsourceMove::where('batch_id', $batch->id)->where('type', 'expired')->latest('id')->lockForUpdate()->get() as $move) {
            $take     = min($quantity, -$move->quantity_change);
            $quantity = round($quantity - $take, 3);
            $rest     = round($move->quantity_change + $take, 3);
            $rest < 0 ? $move->update(['quantity_change' => $rest]) : $move->delete();
            if ($quantity <= 0) {
                break;
            }
        }
    }

    /** When the batch's last day ended, so the waste lands on the right day even if this runs later. */
    public function expiredAt(Business $business, OutsourceBatch|IngredientBatch $batch): CarbonImmutable
    {
        $end = CarbonImmutable::parse($batch->expires_on->toDateString(), $this->timezone($business))->addDay()->setTime(self::DAY_ENDS_AT, 0)
            ->setTimezone(config('app.timezone'));
        $made = CarbonImmutable::parse($batch->created_at);

        return $end->lt($made) ? $made : $end->min(CarbonImmutable::now());
    }

    private static function costOf(array $rows): float
    {
        return array_sum(array_map(fn ($r) => (float) $r['quantity'] * (float) ($r['unit_cost'] ?? 0), $rows));
    }

    private function averageCost(array $rows): ?float
    {
        $quantity = array_sum(array_column($rows, 'quantity'));
        $cost     = self::costOf($rows);

        return $quantity > 0 && $cost > 0 ? round($cost / $quantity, 4) : null;
    }

    /** "8" or "2.5" */
    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }

    private function fireWaste(OutsourceMove $move, string $source): void
    {
        BusinessEvent::fireFor('restaurant.waste.recorded', (int) $move->business_id, [
            'waste' => [
                'source'       => $source,
                'menu_item_id' => $move->menu_item_id,
                'name'         => $move->item_name,
                'quantity'     => -$move->quantity_change,
                'reason'       => $move->reason,
                'cost'         => round(-$move->quantity_change * (float) $move->unit_cost, 2),
                'notes'        => $move->notes,
            ],
        ]);
    }
}
