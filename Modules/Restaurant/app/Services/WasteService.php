<?php

namespace Modules\Restaurant\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Business\Models\Business;
use Modules\Restaurant\Models\ItemRemoval;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;

/**
 * Restaurant > Wastage (desktop): everything thrown away, one entry per event.
 *
 * Waste is stored as ingredient stock movements (type "waste"):
 *  - by hand: one movement, with a reason;
 *  - a cancelled order or a removed dish whose food was made: one movement
 *    per ingredient, all with the same order and note, made in one go.
 * Those order movements are put back together into one entry here. An entry
 * is known by its first (lowest) movement id.
 */
class WasteService
{
    public const SOURCES = ['manual' => 'By hand', 'cancelled' => 'Cancelled order', 'removed' => 'Removed dish'];

    public const PER_PAGE = 30;

    /** Movements of one order event are made in one transaction: seconds apart at most. */
    private const SAME_EVENT_SECONDS = 10;

    private const TYPES = ['dine_in' => 'Dine in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery'];

    public function __construct(private readonly RestaurantReportService $reports) {}

    /**
     * @param  array{from: string, to: string, tz?: ?string, source?: ?string, reason?: ?string, q?: ?string, page?: ?int}  $f  validated
     */
    public function list(Business $business, array $f): array
    {
        $tz    = $this->reports->timezone($business, $f['tz'] ?? null);
        $appTz = (string) config('app.timezone');
        $start = CarbonImmutable::parse($f['from'], $tz)->startOfDay()->setTimezone($appTz)->toDateTimeString();
        $end   = CarbonImmutable::parse($f['to'], $tz)->addDay()->startOfDay()->setTimezone($appTz)->toDateTimeString();

        $all = $this->entries($business, $start, $end, $tz);

        // The reason list is for the whole period, so picking one never hides the others
        $reasons = $all->pluck('reason')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        $q    = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $list = $all
            ->when($f['source'] ?? null, fn (Collection $c, string $s) => $c->where('source', $s))
            ->when($f['reason'] ?? null, fn (Collection $c, string $r) => $c->where('reason', $r))
            ->when($q !== '', fn (Collection $c) => $c->filter(fn (array $e) => str_contains($e['search'], $q)))
            ->values();

        $page  = max(1, (int) ($f['page'] ?? 1));
        $pages = max(1, (int) ceil($list->count() / self::PER_PAGE));
        $page  = min($page, $pages);

        return [
            'data'    => $list->forPage($page, self::PER_PAGE)->map(fn (array $e) => collect($e)->except(['search', 'ingredients', 'lines', 'type'])->all())->values()->all(),
            'meta'    => ['page' => $page, 'pages' => $pages, 'total' => $list->count(), 'per_page' => self::PER_PAGE],
            'tiles'   => $this->tiles($list),
            'reasons' => $reasons,
            'sources' => self::SOURCES,
        ];
    }

    /**
     * Every waste entry made in [start, end) (app timezone), newest first, with
     * its ingredients. Also read by Restaurant > Reports > Wastage.
     *
     * @return Collection<int, array>
     */
    public function entries(Business $business, string $start, string $end, string $tz): Collection
    {
        $rows = $this->rows($business)
            ->where('t.created_at', '>=', $start)->where('t.created_at', '<', $end)
            ->orderBy('t.id')
            ->get();

        $events  = $this->group($rows);
        $orders  = $this->orders($events);
        $removed = $this->removals($events);

        return $events->map(fn (array $e) => $this->summary($e, $orders, $removed, $tz))->sortByDesc('id')->values();
    }

    /** One entry in full: every ingredient, and the order it came from. Null = not this business's waste. */
    public function show(Business $business, int $id, ?string $till = null): ?array
    {
        $first = $this->rows($business)->where('t.id', $id)->first();
        if (! $first) {
            return null;
        }

        $rows = collect([$first]);
        if ($first->reference_type === Order::class) {
            $until = CarbonImmutable::parse($first->created_at)->addSeconds(self::SAME_EVENT_SECONDS)->toDateTimeString();
            $rows  = $this->rows($business)
                ->where('t.id', '>=', $first->id)
                ->where('t.reference_type', Order::class)->where('t.reference_id', $first->reference_id)
                ->where('t.notes', $first->notes)
                ->where('t.created_at', '<=', $until)
                ->orderBy('t.id')
                ->get();
        }

        $tz      = $this->reports->timezone($business, $till);
        $event   = ['rows' => $rows];
        $events  = collect([$event]);
        $orders  = $this->orders($events);
        $removed = $this->removals($events);
        $entry   = collect($this->summary($event, $orders, $removed, $tz))->except(['search', 'ingredients'])->all();

        $order = $first->reference_type === Order::class ? $orders->get((int) $first->reference_id) : null;
        $entry['order'] = $order ? [
            'id'         => $order->id,
            'number'     => $order->order_number,
            'type'       => $order->order_type,
            'type_label' => self::TYPES[$order->order_type] ?? ucfirst(str_replace('_', ' ', (string) $order->order_type)),
            'table'      => $order->table?->name,
            'customer'   => $order->customer_name ?: null,
            'status'     => $order->status,
        ] : null;
        $entry['dishes'] = $this->dishes($entry, $order, $removed->get($first->id));

        return $entry;
    }

    // ── Reading ─────────────────────────────────────────────────────────────

    private function rows(Business $business)
    {
        return DB::table('restaurant_stock_transactions as t')
            ->join('restaurant_ingredients as i', 'i.id', '=', 't.ingredient_id')
            ->where('t.business_id', $business->id)->where('t.type', 'waste')
            ->select([
                't.id', 't.ingredient_id', 't.quantity_change', 't.quantity_after', 't.unit_cost', 't.reason', 't.notes',
                't.reference_type', 't.reference_id', 't.user_name', 't.created_at',
                'i.name', 'i.unit', 'i.cost_per_unit',
            ]);
    }

    /**
     * Rows sorted by id in, events out. Order rows join the open event with the
     * same order and note while it is still seconds old.
     *
     * @return Collection<int, array{rows: Collection}>
     */
    private function group(Collection $rows): Collection
    {
        $events = [];
        $open   = []; // "order id|note" => index in $events

        foreach ($rows as $row) {
            if ($row->reference_type !== Order::class) {
                $events[] = ['rows' => collect([$row])];
                continue;
            }

            $key = $row->reference_id . '|' . $row->notes;
            $at  = CarbonImmutable::parse($row->created_at);
            if (isset($open[$key])) {
                $since = CarbonImmutable::parse($events[$open[$key]]['rows']->first()->created_at);
                if ($at->diffInSeconds($since, true) <= self::SAME_EVENT_SECONDS) {
                    $events[$open[$key]]['rows']->push($row);
                    continue;
                }
            }
            $open[$key] = count($events);
            $events[]   = ['rows' => collect([$row])];
        }

        return collect($events);
    }

    /** @return Collection<int, Order> by id */
    private function orders(Collection $events): Collection
    {
        $ids = $events->map(fn ($e) => $e['rows']->first())
            ->filter(fn ($r) => $r->reference_type === Order::class)
            ->pluck('reference_id')->unique()->values();

        return $ids->isEmpty() ? collect() : Order::with('table')->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * The removal (who, why) behind each "removed dish" event, by the event's first id:
     * same order, food made, saved in the same second or so.
     *
     * @return Collection<int, ItemRemoval>
     */
    private function removals(Collection $events): Collection
    {
        $firsts = $events->map(fn ($e) => $e['rows']->first())->filter(fn ($r) => $this->source($r) === 'removed');
        if ($firsts->isEmpty()) {
            return collect();
        }

        $byOrder = ItemRemoval::whereIn('order_id', $firsts->pluck('reference_id')->unique())->where('food_made', true)
            ->orderBy('id')->get()->groupBy('order_id');

        return $firsts->mapWithKeys(function ($r) use ($byOrder) {
            $at   = CarbonImmutable::parse($r->created_at);
            $name = $this->removedName((string) $r->notes);
            $best = ($byOrder->get($r->reference_id) ?? collect())
                ->filter(fn (ItemRemoval $x) => abs($x->created_at->getTimestamp() - $at->getTimestamp()) <= self::SAME_EVENT_SECONDS)
                // The note has the plain dish name, the removal its options too: "Burger (Large)"
                ->sortBy(fn (ItemRemoval $x) => [$name !== null && ! str_starts_with((string) $x->name, $name) ? 1 : 0, abs($x->created_at->getTimestamp() - $at->getTimestamp())])
                ->first();

            return [$r->id => $best];
        })->filter();
    }

    // ── Shaping ─────────────────────────────────────────────────────────────

    private function source(object $row): string
    {
        if ($row->reference_type !== Order::class) {
            return 'manual';
        }

        // Notes are made by IngredientStockService: "... 2 x Burger removed, food was made"
        return str_contains((string) $row->notes, ' removed') ? 'removed' : 'cancelled';
    }

    /** "Order #A-1: 2 x Burger removed, food was made" => "Burger" */
    private function removedName(string $notes): ?string
    {
        return preg_match('/:\s*\d+\s*x\s*(.+?)\s+removed\b/u', $notes, $m) ? $m[1] : null;
    }

    private function removedQty(string $notes): ?int
    {
        return preg_match('/:\s*(\d+)\s*x\s*.+?\s+removed\b/u', $notes, $m) ? (int) $m[1] : null;
    }

    private function removedTitle(string $notes, ?ItemRemoval $removal): string
    {
        $qty  = $this->removedQty($notes) ?? $removal?->quantity;
        $name = $this->removedName($notes) ?? $removal?->name ?? 'Dish';

        return $qty ? "{$qty} x {$name}" : $name;
    }

    private function line(object $r): array
    {
        $qty  = round(-(float) $r->quantity_change, 3);
        $cost = $r->unit_cost !== null ? (float) $r->unit_cost : (float) $r->cost_per_unit;

        return [
            'ingredient_id' => (int) $r->ingredient_id,
            'name'          => $r->name,
            'unit'          => $r->unit,
            'quantity'      => $qty,
            'unit_cost'     => round($cost, 4),
            // Older rows have no price of their day: today's is used
            'cost_is_today' => $r->unit_cost === null,
            'value'         => round($qty * $cost, 2),
            'stock_after'   => (float) $r->quantity_after,
        ];
    }

    private function summary(array $event, Collection $orders, Collection $removed, string $tz): array
    {
        $rows   = $event['rows'];
        $first  = $rows->first();
        $source = $this->source($first);
        $lines  = $rows->map(fn ($r) => $this->line($r))->values();
        $order  = $source === 'manual' ? null : $orders->get((int) $first->reference_id);
        $removal = $removed->get($first->id);

        $reason = match ($source) {
            'manual'    => $first->reason ?: ($first->notes ?: 'No reason given'),
            'removed'   => $removal?->reason ?: 'Removed dish',
            'cancelled' => 'Order cancelled',
        };

        $title = match ($source) {
            'manual'    => $first->name,
            'removed'   => $this->removedTitle((string) $first->notes, $removal),
            'cancelled' => 'Order ' . ($order?->order_number ?? '#' . $first->reference_id),
        };

        $by = $source === 'removed' && $removal?->removed_by_name ? $removal->removed_by_name : $first->user_name;

        return [
            'id'           => (int) $first->id,
            'source'       => $source,
            'source_label' => self::SOURCES[$source],
            'title'        => $title,
            'reason'       => $reason,
            'notes'        => $source === 'manual' && $first->reason && $first->notes && $first->notes !== $first->reason ? $first->notes : null,
            'order_number' => $order?->order_number,
            'order_type'   => $order ? (self::TYPES[$order->order_type] ?? $order->order_type) : null,
            'type'         => $order?->order_type, // the key, for the order type filter of Reports
            'table'        => $order?->table?->name,
            'ingredients'  => $lines->all(),
            'lines'        => $lines->all(),
            'count'        => $lines->count(),
            // One ingredient: its amount is shown on the card
            'quantity'     => $lines->count() === 1 ? $lines[0]['quantity'] : null,
            'unit'         => $lines->count() === 1 ? $lines[0]['unit'] : null,
            'value'        => round($lines->sum('value'), 2),
            'by'           => $by ?: null,
            'at'           => CarbonImmutable::parse($first->created_at, config('app.timezone'))->setTimezone($tz)->toDateTimeString(),
            'search'       => mb_strtolower(implode(' ', [$title, $reason, $first->notes, $order?->order_number, $by, ...$lines->pluck('name')->all()])),
        ];
    }

    /** @param Collection<int, array> $list */
    private function tiles(Collection $list): array
    {
        $byReason = $list->groupBy('reason')->map(fn ($g) => $g->sum('value'))->sortDesc();
        $byIng    = $list->flatMap(fn ($e) => $e['ingredients'])->groupBy('name')->map(fn ($g) => $g->sum('value'))->sortDesc();

        return [
            'value'          => round($list->sum('value'), 2),
            'entries'        => $list->count(),
            'top_reason'     => $byReason->isNotEmpty() && $byReason->first() > 0 ? ['name' => $byReason->keys()->first(), 'value' => round($byReason->first(), 2)] : null,
            'top_ingredient' => $byIng->isNotEmpty() && $byIng->first() > 0 ? ['name' => $byIng->keys()->first(), 'value' => round($byIng->first(), 2)] : null,
        ];
    }

    /** Which dishes the food was for. */
    private function dishes(array $entry, ?Order $order, ?ItemRemoval $removal): array
    {
        if ($entry['source'] === 'removed') {
            return $removal
                ? [['name' => $removal->name, 'quantity' => (int) $removal->quantity, 'reason' => $removal->reason]]
                : [['name' => $entry['title'], 'quantity' => null, 'reason' => null]];
        }

        if ($entry['source'] === 'cancelled' && $order) {
            return $order->items()->whereNull('combo_parent_id')->get()
                ->map(fn (OrderItem $i) => ['name' => $i->displayName(), 'quantity' => (int) $i->quantity, 'reason' => null])
                ->all();
        }

        return [];
    }
}
