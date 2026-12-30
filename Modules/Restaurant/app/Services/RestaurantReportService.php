<?php

namespace Modules\Restaurant\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Sale;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\StockCount;

/**
 * Restaurant > Reports. Every report has the shape SalesReportExportService
 * prints: columns, rows, totals, tiles and a chart.
 *
 * Rules shared by all of them:
 *  - an order counts on the day it was paid, in the restaurant's own timezone;
 *  - an order whose bill was reverted in Sales is left out;
 *  - profit is dish sales minus food cost: no tax, service charge or delivery fee;
 *  - food cost is the one saved on the order line; older lines use today's
 *    recipe cost ("estimated"); lines with no known cost stay out of profit.
 */
class RestaurantReportService
{
    public const REPORTS = ['overview', 'sales', 'payments', 'dishes', 'food-cost', 'stock', 'wastage'];

    public const KEY_TARGET     = 'restaurant.food_cost_target';
    public const DEFAULT_TARGET = 35.0;

    private const TYPES = ['dine_in' => 'Dine in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery', 'room_service' => 'Room service'];

    /** The first view of each report is its default. */
    private const VIEWS = [
        'overview'  => ['list' => 'Overview'],
        'sales'     => ['day' => 'By day', 'hour' => 'By hour', 'type' => 'By order type', 'category' => 'By category', 'table' => 'By table', 'discounts' => 'Discounts', 'cancelled' => 'Cancelled', 'removed' => 'Removed items'],
        'payments'  => ['method' => 'By method', 'day' => 'By day'],
        'dishes'    => ['quantity' => 'Most sold', 'sales' => 'Highest sales', 'profit' => 'Most profit', 'slow' => 'Slow sellers'],
        'food-cost' => ['all' => 'All dishes', 'high' => 'High cost', 'missing' => 'No cost yet'],
        'stock'     => ['all' => 'All ingredients', 'low' => 'Low or out', 'waste' => 'Waste', 'counts' => 'Stock counts'],
        'wastage'   => ['reason' => 'By reason', 'ingredient' => 'By ingredient', 'source' => 'By source', 'time' => 'Over time', 'entries' => 'All entries'],
    ];

    private const TITLES = [
        'overview' => 'Restaurant Overview', 'sales' => 'Restaurant Sales', 'payments' => 'Restaurant Payments',
        'dishes' => 'Best Sellers', 'food-cost' => 'Food Cost and Margins', 'stock' => 'Ingredient Stock', 'wastage' => 'Wastage',
    ];

    /** @param array{from: string, to: string, type?: ?string, view?: ?string, tz?: ?string} $filters validated */
    public function report(Business $business, string $key, array $filters): array
    {
        $views = self::VIEWS[$key];
        $view  = isset($views[$filters['view'] ?? '']) ? $filters['view'] : array_key_first($views);
        $tz    = $this->timezone($business, $filters['tz'] ?? null);
        $appTz = config('app.timezone');
        $f     = [
            'from'  => $filters['from'],
            'to'    => $filters['to'],
            'type'  => $key === 'stock' ? null : ($filters['type'] ?? null),
            'tz'    => $tz,
            // [start, end) in the app's timezone, which is how times are stored
            'start' => CarbonImmutable::parse($filters['from'], $tz)->startOfDay()->setTimezone($appTz)->toDateTimeString(),
            'end'   => CarbonImmutable::parse($filters['to'], $tz)->addDay()->startOfDay()->setTimezone($appTz)->toDateTimeString(),
        ];

        $body = match ($key) {
            'overview'  => $this->overview($business, $f),
            'sales'     => $this->sales($business, $f, $view),
            'payments'  => $this->payments($business, $f, $view),
            'dishes'    => $this->dishes($business, $f, $view),
            'food-cost' => $this->foodCost($business, $f, $view),
            'stock'     => $this->stock($business, $f, $view),
            'wastage'   => $this->wastage($business, $f, $view),
        };

        $from = CarbonImmutable::parse($f['from'])->format('M j, Y');
        $to   = CarbonImmutable::parse($f['to'])->format('M j, Y');

        return $body + [
            'report'       => $key,
            'title'        => self::TITLES[$key] . (count($views) > 1 ? ' - ' . $views[$view] : ''),
            'description'  => '',
            'view'         => $view,
            'views'        => array_map(fn ($k, $label) => ['key' => $k, 'label' => $label], array_keys($views), $views),
            'filters'      => ['from' => $f['from'], 'to' => $f['to'], 'type' => $f['type']],
            'filter_line'  => ($from === $to ? $from : "{$from} - {$to}") . ($f['type'] ? ' · ' . self::TYPES[$f['type']] : ''),
            'file_base'    => 'restaurant-' . $key . (count($views) > 1 ? '-' . $view : ''),
            'totals'       => [],
            'tiles'        => [],
            'chart'        => null,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /** Dishes whose food cost is above this % of the price are flagged. */
    public function target(Business $business): float
    {
        $saved = (float) $business->getSetting(self::KEY_TARGET, self::DEFAULT_TARGET);

        return $saved >= 1 && $saved <= 100 ? $saved : self::DEFAULT_TARGET;
    }

    public function saveTarget(Business $business, float $target): float
    {
        $business->setSetting(self::KEY_TARGET, round($target, 1));

        return round($target, 1);
    }

    // ── Reports ──────────────────────────────────────────────────────────────

    private function overview(Business $business, array $f): array
    {
        $report = $this->sales($business, $f, $f['from'] === $f['to'] ? 'hour' : 'day');
        $dishes = $this->dishTotals($business, $f);
        $margin = $this->margin($dishes);
        $total  = (float) $report['totals']['total'];
        $orders = (int) $report['totals']['orders'];

        $open = DB::table('restaurant_orders')->where('business_id', $business->id)
            ->when($f['type'], fn ($q, $t) => $q->where('order_type', $t))
            ->whereNotIn('status', OrderService::CLOSED_STATUSES);
        $openCount = (clone $open)->count();
        $owed = (float) (clone $open)->sum('total')
            - (float) DB::table('restaurant_order_payments')->whereIn('order_id', (clone $open)->select('id'))->sum('amount');

        $low = DB::table('restaurant_ingredients')->where('business_id', $business->id)
            ->where(fn ($q) => $q->where('quantity', '<=', 0)->orWhereColumn('quantity', '<=', 'low_stock_threshold'))
            ->orderBy('quantity')->orderBy('name')->get(['name', 'quantity', 'unit']);

        $waste   = $this->wasteEntries($business, $f);
        $reasons = $this->wasteGroups($waste, fn ($e) => $e['reason']);
        $wasted  = round($waste->sum('value'), 2);

        uasort($dishes, fn ($a, $b) => [$b['quantity'], $b['sales']] <=> [$a['quantity'], $a['sales']]);

        return [
            'description' => $this->costNote($margin),
            'tiles'       => [
                $this->tile('Sales', $total, 'money', $orders . ($orders === 1 ? ' paid order' : ' paid orders')),
                $this->tile('Average bill', $report['totals']['average'], 'money'),
                ...$this->marginTiles($margin, $this->target($business)),
                $this->tile('Open orders', $openCount, 'int', number_format(max(0, $owed), 2) . ' to collect'),
                $this->tile('Low stock', $low->count(), 'int', $low->count() === 1 ? 'ingredient' : 'ingredients', $low->isNotEmpty() ? 'bad' : ''),
            ],
            'panels' => [
                'dishes'    => array_map(
                    fn ($d) => ['name' => $d['name'], 'quantity' => $d['quantity'], 'sales' => round($d['sales'], 2)],
                    array_slice(array_values($dishes), 0, 5),
                ),
                'payments'  => $this->payments($business, $f, 'method')['rows'],
                'low_stock' => $low->take(5)->map(fn ($i) => ['name' => $i->name, 'quantity' => (float) $i->quantity, 'unit' => $i->unit])->all(),
                'waste'     => [
                    'value'   => $wasted,
                    'pct'     => $margin['sales'] > 0 ? $this->pct($wasted, $margin['sales']) : null,
                    'entries' => $waste->count(),
                    'reasons' => array_map(fn ($r) => ['name' => $r['name'], 'value' => $r['value']], array_slice($reasons, 0, 4)),
                ],
            ],
        ] + $report;
    }

    private function sales(Business $business, array $f, string $view): array
    {
        if ($view === 'cancelled') {
            return $this->cancelled($business, $f);
        }
        if ($view === 'removed') {
            return $this->removedItems($business, $f);
        }
        if ($view === 'discounts') {
            return $this->discounts($business, $f);
        }
        if ($view === 'category') {
            return $this->byCategory($business, $f);
        }

        $blank  = ['orders' => 0, 'dishes' => 0.0, 'discount' => 0.0, 'service' => 0.0, 'tax' => 0.0, 'delivery' => 0.0, 'total' => 0.0];
        $rows   = $view === 'day' ? $this->emptyDays($f, $blank) : [];
        $tables = $view === 'table'
            ? DB::table('restaurant_tables')->where('business_id', $business->id)->pluck('name', 'id')->all()
            : [];

        $orders = $this->paidOrders($business, $f)->select([
            'o.order_type', 'o.table_id', 'o.subtotal', 'o.discount_amount', 'o.service_charge', 'o.tax_amount', 'o.delivery_fee', 'o.total',
        ])->selectRaw('COALESCE(s.sold_at, o.updated_at) as paid_at');

        foreach ($orders->cursor() as $o) {
            $paidAt = $this->local($o->paid_at, $f['tz']);
            [$key, $name] = match ($view) {
                'hour'  => [$paidAt->hour, $this->hourLabel($paidAt->hour)],
                'type'  => [$o->order_type, self::TYPES[$o->order_type] ?? ucfirst((string) $o->order_type)],
                'table' => $o->table_id ? ["t{$o->table_id}", $tables[$o->table_id] ?? 'Deleted table'] : ['none', 'No table'],
                default => [$paidAt->toDateString(), $paidAt->toDateString()],
            };
            $rows[$key] ??= ['name' => $name] + $blank;
            $rows[$key]['orders']++;
            $rows[$key]['dishes']   += (float) $o->subtotal;
            $rows[$key]['discount'] += (float) $o->discount_amount;
            $rows[$key]['service']  += (float) $o->service_charge;
            $rows[$key]['tax']      += (float) $o->tax_amount;
            $rows[$key]['delivery'] += (float) $o->delivery_fee;
            $rows[$key]['total']    += (float) $o->total;
        }

        if ($view === 'hour' && $rows) {
            // Quiet hours between the first and last sale still show
            foreach (range(min(array_keys($rows)), max(array_keys($rows))) as $h) {
                $rows[$h] ??= ['name' => $this->hourLabel($h)] + $blank;
            }
            ksort($rows);
        } elseif (in_array($view, ['type', 'table'], true)) {
            uasort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);
        }

        $rows   = array_map(fn ($r) => $this->withAverage($r), array_values($rows));
        $totals = $this->withAverage($this->sumRows($rows, array_keys($blank)));
        $isTime = in_array($view, ['day', 'hour'], true);

        return [
            'columns' => array_values(array_filter([
                $this->col('name', ['day' => 'Day', 'hour' => 'Hour', 'type' => 'Order type', 'table' => 'Table'][$view], $view === 'day' ? 'date' : 'text'),
                $this->col('orders', 'Orders', 'int'),
                $this->col('dishes', 'Dish sales', 'money'),
                $totals['discount'] > 0 ? $this->col('discount', 'Discount', 'money') : null,
                $this->col('service', 'Service charge', 'money'),
                $this->col('tax', 'Tax', 'money'),
                $this->col('delivery', 'Delivery fees', 'money'),
                $this->col('total', 'Total', 'money'),
                $this->col('average', 'Average bill', 'money'),
            ])),
            'rows'   => $totals['orders'] ? $rows : [],
            'totals' => $totals,
            'tiles'  => [
                $this->tile('Sales', $totals['total'], 'money'),
                $this->tile('Orders', $totals['orders'], 'int'),
                $this->tile('Average bill', $totals['average'], 'money'),
                $this->tile('Service charge', $totals['service'], 'money'),
                $this->tile('Tax', $totals['tax'], 'money'),
                $this->tile('Delivery fees', $totals['delivery'], 'money'),
                ...($totals['discount'] > 0 ? [$this->tile('Discounts', $totals['discount'], 'money')] : []),
            ],
            'chart' => $totals['orders']
                ? $this->chart($isTime ? 'time' : 'group', 'Sales ' . lcfirst(self::VIEWS['sales'][$view]), $rows, 'total', 'money', $view === 'day')
                : null,
        ];
    }

    private function cancelled(Business $business, array $f): array
    {
        $rows = DB::table('restaurant_orders')->where('business_id', $business->id)
            ->where('status', Order::STATUS_CANCELLED)
            ->where('updated_at', '>=', $f['start'])->where('updated_at', '<', $f['end'])
            ->when($f['type'], fn ($q, $t) => $q->where('order_type', $t))
            ->orderByDesc('updated_at')
            ->get(['order_number', 'order_type', 'customer_name', 'total', 'updated_at'])
            ->map(fn ($o) => [
                'name'     => $o->order_number,
                'at'       => $this->local($o->updated_at, $f['tz'])->toDateTimeString(),
                'type'     => self::TYPES[$o->order_type] ?? $o->order_type,
                'customer' => $o->customer_name,
                'total'    => (float) $o->total,
            ])->all();
        $total = round(array_sum(array_column($rows, 'total')), 2);

        return [
            'description' => 'Cancelled orders are not part of any sales figure.',
            'columns' => [
                $this->col('name', 'Order'), $this->col('at', 'Cancelled', 'datetime'), $this->col('type', 'Order type'),
                $this->col('customer', 'Customer'), $this->col('total', 'Bill total', 'money'),
            ],
            'rows'   => $rows,
            'totals' => ['total' => $total],
            'tiles'  => [$this->tile('Cancelled orders', count($rows), 'int'), $this->tile('Bill total', $total, 'money')],
        ];
    }

    /** Paid orders with a discount: how much, why and who gave it. */
    private function discounts(Business $business, array $f): array
    {
        $tables = DB::table('restaurant_tables')->where('business_id', $business->id)->pluck('name', 'id')->all();
        $rows   = $this->paidOrders($business, $f)->where('o.discount_amount', '>', 0)
            ->select(['o.order_number', 'o.order_type', 'o.table_id', 'o.subtotal', 'o.discount_amount', 'o.discount_type', 'o.discount_value', 'o.discount_reason', 'o.discount_by_name', 'o.total'])
            ->selectRaw('COALESCE(s.sold_at, o.updated_at) as paid_at')
            ->orderByDesc('paid_at')->get()
            ->map(fn ($o) => [
                'name'     => $o->order_number,
                'at'       => $this->local($o->paid_at, $f['tz'])->toDateTimeString(),
                'place'    => $o->table_id ? ($tables[$o->table_id] ?? 'Deleted table') : (self::TYPES[$o->order_type] ?? $o->order_type),
                'dishes'   => (float) $o->subtotal,
                'discount' => (float) $o->discount_amount,
                'kind'     => $o->discount_type === BillDiscountService::PERCENT ? rtrim(rtrim(number_format((float) $o->discount_value, 2, '.', ''), '0'), '.') . '%' : 'Amount',
                'reason'   => $o->discount_reason ?? '-',
                'by'       => $o->discount_by_name ?? '-',
                'total'    => (float) $o->total,
            ])->all();
        $totals = $this->sumRows($rows, ['dishes', 'discount', 'total']);

        return [
            'description' => 'Each order of a bill is listed with its part of the discount.',
            'columns' => [
                $this->col('name', 'Order'), $this->col('at', 'Paid', 'datetime'), $this->col('place', 'Table or type'),
                $this->col('dishes', 'Dish sales', 'money'), $this->col('discount', 'Discount', 'money'), $this->col('kind', 'Given as'),
                $this->col('reason', 'Reason'), $this->col('by', 'Given by'), $this->col('total', 'Paid', 'money'),
            ],
            'rows'   => $rows,
            'totals' => $totals,
            'tiles'  => [
                $this->tile('Discounts', $totals['discount'], 'money'),
                $this->tile('Orders', count($rows), 'int'),
                $this->tile('Of dish sales', $this->pct($totals['discount'], $totals['dishes']), 'pct'),
            ],
        ];
    }

    /** Dishes taken off an order after it went to the kitchen: who, when and why. */
    private function removedItems(Business $business, array $f): array
    {
        $rows = DB::table('restaurant_item_removals as r')->join('restaurant_orders as o', 'o.id', '=', 'r.order_id')
            ->where('r.business_id', $business->id)
            ->where('r.created_at', '>=', $f['start'])->where('r.created_at', '<', $f['end'])
            ->when($f['type'], fn ($q, $t) => $q->where('o.order_type', $t))
            ->orderByDesc('r.id')
            ->get(['r.name', 'r.quantity', 'r.unit_price', 'r.reason', 'r.food_made', 'r.removed_by_name', 'r.created_at', 'o.order_number'])
            ->map(fn ($r) => [
                'name'     => $r->name,
                'quantity' => (int) $r->quantity,
                'value'    => round((float) $r->unit_price * $r->quantity, 2),
                'order'    => $r->order_number,
                'at'       => $this->local($r->created_at, $f['tz'])->toDateTimeString(),
                'reason'   => $r->reason ?? '-',
                'made'     => $r->food_made ? 'Yes' : 'No',
                'by'       => $r->removed_by_name ?? '-',
            ])->all();
        $totals = $this->sumRows($rows, ['quantity', 'value']);

        return [
            'description' => 'Dishes taken off an order after it was sent to the kitchen. A reason is asked once cooking has started.',
            'columns' => [
                $this->col('name', 'Dish'), $this->col('quantity', 'Quantity', 'int'), $this->col('value', 'Value', 'money'),
                $this->col('order', 'Order'), $this->col('at', 'Removed', 'datetime'), $this->col('reason', 'Reason'),
                $this->col('made', 'Food made'), $this->col('by', 'Removed by'),
            ],
            'rows'   => $rows,
            'totals' => $totals,
            'tiles'  => [
                $this->tile('Dishes removed', $totals['quantity'], 'int'),
                $this->tile('Value', $totals['value'], 'money'),
                $this->tile('Already made', array_sum(array_map(fn ($r) => $r['made'] === 'Yes' ? $r['quantity'] : 0, $rows)), 'int', 'Counted as waste'),
            ],
        ];
    }

    private function byCategory(Business $business, array $f): array
    {
        $keys = ['quantity', 'sales', 'known_sales', 'raw_cost'];
        $rows = [];
        foreach ($this->dishTotals($business, $f) as $d) {
            $rows[$d['category']] ??= ['name' => $d['category'], 'quantity' => 0, 'sales' => 0.0, 'known_sales' => 0.0, 'raw_cost' => 0.0];
            foreach ($keys as $k) {
                $rows[$d['category']][$k] += $d[$k];
            }
        }
        $totals = $this->sumRows($rows, $keys);
        $rows   = array_map(fn ($r) => $this->withMargin($r) + ['share' => $this->pct($r['sales'], $totals['sales'])], array_values($rows));
        usort($rows, fn ($a, $b) => $b['sales'] <=> $a['sales']);

        return [
            'description' => 'Dish sales only: service charge, tax and delivery fees are left out.',
            'columns' => [
                $this->col('name', 'Category'), $this->col('quantity', 'Sold', 'int'), $this->col('sales', 'Dish sales', 'money'),
                $this->col('share', 'Share', 'pct'), $this->col('cost', 'Food cost', 'money'), $this->col('profit', 'Profit', 'money'),
            ],
            'rows'   => $rows,
            'totals' => $this->withMargin($totals),
            'tiles'  => [
                $this->tile('Dish sales', round($totals['sales'], 2), 'money'),
                $this->tile('Items sold', $totals['quantity'], 'int'),
                $this->tile('Categories', count($rows), 'int'),
            ],
            'chart' => $this->chart('group', 'Dish sales by category', $rows, 'sales', 'money'),
        ];
    }

    /** Money taken in the period, including parts of split bills that are still open. */
    private function payments(Business $business, array $f, string $view): array
    {
        $entries = [];
        $whole   = $this->paidOrders($business, $f)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('restaurant_order_payments as p')->whereColumn('p.order_id', 'o.id'))
            ->select(['o.total as amount', 's.payment_method', 'o.payment_method as paid_by'])->selectRaw('COALESCE(s.sold_at, o.updated_at) as paid_at');
        foreach ($whole->cursor() as $r) {
            $entries[] = [$this->paidBy($r), (float) $r->amount, $r->paid_at];
        }

        $split = 0.0;
        $parts = DB::table('restaurant_order_payments as p')
            ->join('restaurant_orders as o', 'o.id', '=', 'p.order_id')
            ->leftJoin('pos_sales as s', 's.id', '=', 'p.sale_id')
            ->where('p.business_id', $business->id)
            ->where(fn ($q) => $q->whereNull('s.id')->orWhere('s.status', '!=', Sale::STATUS_VOID))
            ->when($f['type'], fn ($q, $t) => $q->where('o.order_type', $t))
            ->whereRaw('COALESCE(s.sold_at, p.created_at) >= ?', [$f['start']])
            ->whereRaw('COALESCE(s.sold_at, p.created_at) < ?', [$f['end']])
            ->select(['p.amount', 's.payment_method', 'p.payment_method as paid_by'])->selectRaw('COALESCE(s.sold_at, p.created_at) as paid_at');
        foreach ($parts->cursor() as $r) {
            $entries[] = [$this->paidBy($r), (float) $r->amount, $r->paid_at];
            $split    += (float) $r->amount;
        }

        $byDay = $view === 'day';
        $blank = ['payments' => 0, 'amount' => 0.0];
        $rows  = $byDay ? $this->emptyDays($f, $blank) : [];
        foreach ($entries as [$method, $amount, $at]) {
            $key = $byDay ? $this->local($at, $f['tz'])->toDateString() : (string) $method;
            $rows[$key] ??= ['name' => $byDay ? $key : $this->methodLabel($method)] + $blank;
            $rows[$key]['payments']++;
            $rows[$key]['amount'] += $amount;
        }

        $totals = $this->sumRows($rows, ['payments', 'amount']);
        $rows   = array_map(fn ($r) => [
            'name'     => $r['name'],
            'payments' => $r['payments'],
            'amount'   => round($r['amount'], 2),
            'share'    => $this->pct($r['amount'], $totals['amount']),
        ], array_values($rows));
        if (! $byDay) {
            usort($rows, fn ($a, $b) => $b['amount'] <=> $a['amount']);
        }

        return [
            'description' => 'Every payment taken in this period, including parts of split bills that are not fully paid yet.'
                . (in_array(Order::PAID_TO_ROOM, array_column($entries, 0), true) ? ' Room: charged to a hotel room, the guest pays at check-out.' : ''),
            'columns' => [
                $this->col('name', $byDay ? 'Day' : 'Payment method', $byDay ? 'date' : 'text'),
                $this->col('payments', 'Payments', 'int'), $this->col('amount', 'Amount', 'money'), $this->col('share', 'Share', 'pct'),
            ],
            'rows'   => $entries ? $rows : [],
            'totals' => $totals,
            'tiles'  => [
                $this->tile('Money taken', $totals['amount'], 'money'),
                $this->tile('Payments', $totals['payments'], 'int'),
                $this->tile('From split bills', round($split, 2), 'money'),
            ],
            'chart' => $entries
                ? $this->chart($byDay ? 'time' : 'group', 'Payments ' . lcfirst(self::VIEWS['payments'][$view]), $rows, 'amount', 'money', $byDay)
                : null,
        ];
    }

    private function dishes(Business $business, array $f, string $view): array
    {
        $dishes = $this->dishTotals($business, $f);
        $note   = $this->costNote($this->margin($dishes));

        if ($view === 'slow') {
            // Only dishes still on sale, including the ones nobody ordered
            $dishes = $this->menuItems($business)->where('m.is_available', true)->get()
                ->map(fn ($m) => $dishes["m{$m->id}"] ?? $this->blankDish($m->name, $m->category ?? 'No category'))->all();
        }

        $rows = array_map(fn ($d) => $this->withMargin($d), array_values($dishes));
        usort($rows, match ($view) {
            'sales'  => fn ($a, $b) => [$b['sales'], $a['name']] <=> [$a['sales'], $b['name']],
            'profit' => fn ($a, $b) => [$b['profit'] ?? -INF, $a['name']] <=> [$a['profit'] ?? -INF, $b['name']],
            'slow'   => fn ($a, $b) => [$a['quantity'], $a['name']] <=> [$b['quantity'], $b['name']],
            default  => fn ($a, $b) => [$b['quantity'], $b['sales'], $a['name']] <=> [$a['quantity'], $a['sales'], $b['name']],
        });
        $totals = $this->withMargin($this->sumRows($rows, ['quantity', 'sales', 'known_sales', 'raw_cost']));
        [$chartKey, $chartType] = ['sales' => ['sales', 'money'], 'profit' => ['profit', 'money']][$view] ?? ['quantity', 'int'];

        return [
            'description' => $note,
            'columns' => [
                $this->col('name', 'Dish'), $this->col('category', 'Category'), $this->col('quantity', 'Sold', 'int'),
                $this->col('sales', 'Sales', 'money'), $this->col('cost', 'Food cost', 'money'),
                $this->col('profit', 'Profit', 'money'), $this->col('margin', 'Margin', 'pct'),
            ],
            'rows'   => $rows,
            'totals' => $totals,
            'tiles'  => [
                $this->tile('Items sold', $totals['quantity'], 'int'),
                $this->tile('Dish sales', $totals['sales'], 'money'),
                $this->tile('Gross profit', $totals['profit'], 'money', 'Dish sales minus food cost'),
                $view === 'slow'
                    ? $this->tile('Not sold at all', count(array_filter($rows, fn ($r) => $r['quantity'] === 0)), 'int')
                    : $this->tile('Different dishes', count($rows), 'int'),
            ],
            'chart' => $view === 'slow' ? null : $this->chart('group', 'Top 10 - ' . lcfirst(self::VIEWS['dishes'][$view]), $rows, $chartKey, $chartType),
        ];
    }

    /** Each dish on the menu: what one plate costs today, next to what the period really sold. */
    private function foodCost(Business $business, array $f, string $view): array
    {
        $sold    = $this->dishTotals($business, $f);
        $margin  = $this->margin($sold);
        $target  = $this->target($business);
        $recipes = $this->recipeCosts($business);

        $rows = $this->menuItems($business)->get()->map(function ($m) use ($sold, $recipes, $target) {
            $recipe = $recipes[$m->id] ?? null;
            $cost   = $recipe && $recipe['cost'] > 0 ? $recipe['cost'] : null;
            $price  = (float) $m->price;
            $pct    = $cost !== null && $price > 0 ? round($cost / $price * 100, 1) : null;
            $period = $this->withMargin($sold["m{$m->id}"] ?? $this->blankDish($m->name, ''));

            return [
                'name'         => $m->name,
                'category'     => $m->category ?? 'No category',
                'price'        => $price,
                'plate_cost'   => $cost === null ? null : round($cost, 2),
                'plate_profit' => $cost === null ? null : round($price - $cost, 2),
                'cost_pct'     => $pct,
                'status'       => match (true) {
                    ! $recipe                       => 'No recipe',
                    $cost === null                  => 'No ingredient prices',
                    $pct !== null && $pct > $target => 'High cost',
                    $recipe['unpriced'] > 0         => 'Some prices missing',
                    default                         => 'OK',
                },
                'quantity'     => $period['quantity'],
                'profit'       => $period['profit'],
            ];
        });

        $high    = $rows->where('status', 'High cost');
        $missing = $rows->whereIn('status', ['No recipe', 'No ingredient prices', 'Some prices missing']);
        $list    = ['high' => $high, 'missing' => $missing][$view] ?? $rows;
        $list    = $list->sortByDesc(fn ($r) => $r['cost_pct'] ?? -1)->values()->all();

        return [
            'description' => trim('Plate cost uses the recipe and today\'s ingredient prices. ' . $this->costNote($margin)),
            'target'  => $target,
            'columns' => [
                $this->col('name', 'Dish'), $this->col('category', 'Category'), $this->col('price', 'Price', 'money'),
                $this->col('plate_cost', 'Plate cost', 'money'), $this->col('plate_profit', 'Profit per plate', 'money'),
                $this->col('cost_pct', 'Food cost', 'pct'), $this->col('status', 'Status'),
                $this->col('quantity', 'Sold', 'int'), $this->col('profit', 'Profit in period', 'money'),
            ],
            'rows'   => $list,
            'totals' => $this->sumRows($list, ['quantity', 'profit']),
            'tiles'  => [
                ...$this->marginTiles($margin, $target),
                $this->tile('High cost dishes', $high->count(), 'int', "Over {$this->num($target)}% of the price", $high->isNotEmpty() ? 'bad' : ''),
                $this->tile('No cost yet', $missing->count(), 'int', 'Recipe or prices missing'),
            ],
        ];
    }

    /** Everything thrown away: by hand, and food already made for a dish or order that was cancelled. */
    private function waste(Business $business, array $f): array
    {
        $rows = DB::table('restaurant_stock_transactions as t')->join('restaurant_ingredients as i', 'i.id', '=', 't.ingredient_id')
            ->where('t.business_id', $business->id)->where('t.type', 'waste')
            ->where('t.created_at', '>=', $f['start'])->where('t.created_at', '<', $f['end'])
            ->orderByDesc('t.id')
            ->get(['i.name', 'i.unit', 'i.cost_per_unit', 't.unit_cost', 't.quantity_change', 't.reason', 't.notes', 't.reference_type', 't.user_name', 't.created_at'])
            ->map(fn ($t) => [
                'name'     => $t->name,
                'quantity' => -(float) $t->quantity_change,
                'unit'     => $t->unit,
                'value'    => round(-(float) $t->quantity_change * (float) ($t->unit_cost ?? $t->cost_per_unit), 2),
                // Entered on the web: only a note
                'reason'   => $t->reason ?? ($t->reference_type === Order::class ? 'Cancelled or removed dish' : ($t->notes ?: '-')),
                'at'       => $this->local($t->created_at, $f['tz'])->toDateTimeString(),
                'by'       => $t->user_name ?? '-',
            ])->all();

        $reasons = [];
        foreach ($rows as $r) {
            $reasons[$r['reason']] = ['name' => $r['reason'], 'value' => ($reasons[$r['reason']]['value'] ?? 0) + $r['value']];
        }
        usort($reasons, fn ($a, $b) => $b['value'] <=> $a['value']);
        $total = $this->sumRows($rows, ['value']);

        return [
            'description' => 'Ingredients thrown away, also food already made for a dish or order that was cancelled.',
            'columns' => [
                $this->col('name', 'Ingredient'), $this->col('quantity', 'Wasted', 'qty'), $this->col('unit', 'Unit'), $this->col('value', 'Value', 'money'),
                $this->col('reason', 'Reason'), $this->col('at', 'When', 'datetime'), $this->col('by', 'Entered by'),
            ],
            'rows'   => $rows,
            'totals' => $total,
            'tiles'  => [
                $this->tile('Wasted value', $total['value'], 'money'),
                $this->tile('Entries', count($rows), 'int'),
                ...($reasons ? [$this->tile('Biggest reason', $reasons[0]['name'], 'text', 'By value')] : []),
            ],
            'chart' => $this->chart('group', 'Wasted value by reason', $reasons, 'value', 'money'),
        ];
    }

    /**
     * Reports > Wastage: waste entries as the Wastage tab shows them (one
     * cancelled order is one entry), added up by reason, ingredient, source or time.
     */
    private function wastage(Business $business, array $f, string $view): array
    {
        $entries = $this->wasteEntries($business, $f);
        $total   = round($entries->sum('value'), 2);
        $sales   = $this->sumRows($this->dishTotals($business, $f), ['sales'])['sales'];
        $reasons = $this->wasteGroups($entries, fn ($e) => $e['reason']);
        $share   = fn (array $rows) => array_map(fn ($r) => $r + ['share' => $this->pct($r['value'], $total)], $rows);
        $money   = [$this->col('entries', 'Entries', 'int'), $this->col('value', 'Value', 'money'), $this->col('share', 'Share', 'pct')];
        $chart   = null;

        switch ($view) {
            case 'ingredient':
                $byIng = [];
                foreach ($entries as $e) {
                    foreach ($e['ingredients'] as $l) {
                        $k = $l['ingredient_id'];
                        $byIng[$k] ??= ['name' => $l['name'], 'quantity' => 0.0, 'unit' => $l['unit'], 'entries' => 0, 'value' => 0.0];
                        $byIng[$k]['quantity'] += $l['quantity'];
                        $byIng[$k]['entries']++;
                        $byIng[$k]['value'] += $l['value'];
                    }
                }
                $rows = array_map(fn ($r) => ['quantity' => round($r['quantity'], 3), 'value' => round($r['value'], 2)] + $r, array_values($byIng));
                usort($rows, fn ($a, $b) => [$b['value'], $a['name']] <=> [$a['value'], $b['name']]);
                $rows    = $share($rows);
                $columns = [$this->col('name', 'Ingredient or item'), $this->col('quantity', 'Wasted', 'qty'), $this->col('unit', 'Unit'), ...$money];
                $chart   = $this->chart('group', 'Most wasted ingredients by value', $rows, 'value', 'money');
                break;

            case 'source':
                $rows    = $share($this->wasteGroups($entries, fn ($e) => $e['source_label']));
                $columns = [$this->col('name', 'Source'), ...$money];
                $chart   = $this->chart('group', 'Wasted value by source', $rows, 'value', 'money');
                break;

            case 'time':
                $byHour = $f['from'] === $f['to'];
                $blank  = ['entries' => 0, 'value' => 0.0];
                $rows   = $byHour ? [] : $this->emptyDays($f, $blank);
                foreach ($entries as $e) {
                    $at  = CarbonImmutable::parse($e['at']); // already in the restaurant's timezone
                    $key = $byHour ? $at->hour : $at->toDateString();
                    $rows[$key] ??= ['name' => $byHour ? $this->hourLabel($at->hour) : $key] + $blank;
                    $rows[$key]['entries']++;
                    $rows[$key]['value'] += $e['value'];
                }
                if ($byHour && $rows) {
                    // Quiet hours between the first and last entry still show
                    foreach (range(min(array_keys($rows)), max(array_keys($rows))) as $h) {
                        $rows[$h] ??= ['name' => $this->hourLabel($h)] + $blank;
                    }
                }
                ksort($rows);
                $rows    = $entries->isEmpty() ? [] : $share(array_map(fn ($r) => ['value' => round($r['value'], 2)] + $r, array_values($rows)));
                $columns = [$this->col('name', $byHour ? 'Hour' : 'Day', $byHour ? 'text' : 'date'), ...$money];
                $chart   = $rows ? $this->chart('time', 'Wasted value by ' . ($byHour ? 'hour' : 'day'), $rows, 'value', 'money', ! $byHour) : null;
                break;

            case 'entries':
                $rows = $entries->map(fn ($e) => [
                    'at'      => $e['at'],
                    'name'    => $e['title'],
                    'source'  => $e['source_label'],
                    'reason'  => $e['reason'],
                    'type'    => $e['order_type'] ?? '-',
                    'value'   => $e['value'],
                    'by'      => $e['by'] ?? '-',
                ])->all();
                $columns = [
                    $this->col('at', 'When', 'datetime'), $this->col('name', 'What'), $this->col('source', 'Source'),
                    $this->col('reason', 'Reason'), $this->col('type', 'Order type'), $this->col('value', 'Value', 'money'), $this->col('by', 'Entered by'),
                ];
                break;

            default: // reason
                $rows    = $share($reasons);
                $columns = [$this->col('name', 'Reason'), ...$money];
                $chart   = $this->chart('group', 'Wasted value by reason', $rows, 'value', 'money');
        }

        $notes = ['Everything thrown away: by hand, outsourced food that expired, and food already made for a dish or order that was cancelled.'];
        if ($entries->contains(fn ($e) => collect($e['ingredients'])->contains('cost_is_today', true))) {
            $notes[] = 'Some older entries are valued at today\'s ingredient prices.';
        }
        if ($f['type']) {
            $notes[] = 'The order type only filters waste from orders. Waste recorded by hand and expired food are always counted.';
        }
        $top = $reasons && $reasons[0]['value'] > 0 ? $reasons[0] : null;

        return [
            'description' => implode(' ', $notes),
            'columns'     => $columns,
            'rows'        => $rows,
            'totals'      => ['entries' => $entries->count(), 'value' => $total],
            'tiles'       => [
                $this->tile('Wasted value', $total, 'money'),
                $this->tile('Of dish sales', $sales > 0 ? $this->pct($total, $sales) : null, 'pct', $sales > 0 ? number_format($sales, 2) . ' dish sales' : 'No sales yet'),
                $this->tile('Entries', $entries->count(), 'int'),
                $this->tile('Biggest reason', $top['name'] ?? '-', 'text', $top ? number_format($top['value'], 2) : ''),
            ],
            'chart'       => $chart,
        ];
    }

    /** Waste entries of the period. The order type filter only takes out waste from orders of another type. */
    private function wasteEntries(Business $business, array $f): Collection
    {
        // Resolved here, not in the constructor: WasteService itself needs this service
        return app(WasteService::class)->entries($business, $f['start'], $f['end'], $f['tz'])
            ->when($f['type'], fn (Collection $c, string $t) => $c->filter(fn ($e) => $e['type'] === null || $e['type'] === $t))
            ->values();
    }

    /** @return list<array{name: string, entries: int, value: float}> biggest value first */
    private function wasteGroups(Collection $entries, callable $key): array
    {
        return $entries->groupBy($key)
            ->map(fn (Collection $g, $name) => ['name' => (string) $name, 'entries' => $g->count(), 'value' => round($g->sum('value'), 2)])
            ->sortBy([['value', 'desc'], ['name', 'asc']])
            ->values()->all();
    }

    /** What was missing or extra each time somebody counted the real stock. */
    private function stockCounts(Business $business, array $f): array
    {
        $counts = StockCount::with('items')->where('business_id', $business->id)
            ->where('created_at', '>=', $f['start'])->where('created_at', '<', $f['end'])->latest('id')->get();

        $rows = [];
        foreach ($counts as $count) {
            foreach ($count->items->filter(fn ($i) => $i->difference() != 0)->sortBy(fn ($i) => $i->value()) as $i) {
                $rows[] = [
                    'name'       => $i->name,
                    'expected'   => $i->expected,
                    'counted'    => $i->counted,
                    'difference' => $i->difference(),
                    'unit'       => $i->unit,
                    'value'      => $i->value(),
                    'at'         => $this->local((string) $count->created_at, $f['tz'])->toDateTimeString(),
                    'by'         => $count->user_name ?? '-',
                    'notes'      => $count->notes ?? '',
                ];
            }
        }
        $values  = array_column($rows, 'value');
        $missing = round(-array_sum(array_filter($values, fn ($v) => $v < 0)), 2);

        return [
            'description' => 'Below zero is missing, above zero is more than the system knew about. Ingredients that matched are not listed.',
            'columns' => [
                $this->col('name', 'Ingredient'), $this->col('expected', 'System had', 'qty'), $this->col('counted', 'Counted', 'qty'),
                $this->col('difference', 'Difference', 'qty'), $this->col('unit', 'Unit'), $this->col('value', 'Value', 'money'),
                $this->col('at', 'Counted on', 'datetime'), $this->col('by', 'Counted by'), $this->col('notes', 'Note'),
            ],
            'rows'   => $rows,
            'totals' => $this->sumRows($rows, ['value']),
            'tiles'  => [
                $this->tile('Counts', $counts->count(), 'int'),
                $this->tile('Ingredients counted', $counts->sum(fn ($c) => $c->items->count()), 'int'),
                $this->tile('Missing', $missing, 'money', '', $missing > 0 ? 'bad' : ''),
                $this->tile('Extra', round(array_sum(array_filter($values, fn ($v) => $v > 0)), 2), 'money'),
            ],
        ];
    }

    private function stock(Business $business, array $f, string $view): array
    {
        if ($view === 'waste') {
            return $this->waste($business, $f);
        }
        if ($view === 'counts') {
            return $this->stockCounts($business, $f);
        }

        // Stock put back by a cancelled order is saved as an adjustment: take it off "used"
        $moves = DB::table('restaurant_stock_transactions')->where('business_id', $business->id)
            ->where('created_at', '>=', $f['start'])->where('created_at', '<', $f['end'])
            ->groupBy('ingredient_id')
            ->select('ingredient_id')
            ->selectRaw("SUM(CASE WHEN type = 'purchase' THEN quantity_change ELSE 0 END) as bought")
            ->selectRaw("SUM(CASE WHEN type = 'waste' THEN -quantity_change ELSE 0 END) as wasted")
            // Waste keeps the price of its day; older rows have none and use today's
            ->selectRaw("SUM(CASE WHEN type = 'waste' THEN -quantity_change * unit_cost ELSE 0 END) as wasted_known")
            ->selectRaw("SUM(CASE WHEN type = 'waste' AND unit_cost IS NULL THEN -quantity_change ELSE 0 END) as wasted_unpriced")
            ->selectRaw("SUM(CASE WHEN type = 'deduction' OR (type = 'adjustment' AND reference_type = ?) THEN -quantity_change ELSE 0 END) as used", [Order::class])
            ->get()->keyBy('ingredient_id');

        $rows = DB::table('restaurant_ingredients')->where('business_id', $business->id)->orderBy('name')->get()
            ->map(function ($i) use ($moves) {
                $qty  = (float) $i->quantity;
                $cost = (float) $i->cost_per_unit;
                $m    = $moves[$i->id] ?? null;
                [$used, $bought, $wasted] = [(float) ($m->used ?? 0), (float) ($m->bought ?? 0), (float) ($m->wasted ?? 0)];

                return [
                    'name'         => $i->name,
                    'quantity'     => $qty,
                    'unit'         => $i->unit,
                    'status'       => match (true) {
                        $qty <= 0 => 'Out of stock',
                        $i->low_stock_threshold !== null && $qty <= (float) $i->low_stock_threshold => 'Low',
                        default => 'OK',
                    },
                    'value'        => round(max(0, $qty) * $cost, 2),
                    'used'         => $used,
                    'used_value'   => round($used * $cost, 2),
                    'bought'       => $bought,
                    'wasted'       => $wasted,
                    'wasted_value' => round((float) ($m->wasted_known ?? 0) + (float) ($m->wasted_unpriced ?? 0) * $cost, 2),
                ];
            });

        $out  = $rows->where('status', 'Out of stock')->count();
        $low  = $rows->where('status', 'Low')->count();
        $rank = ['Out of stock' => 0, 'Low' => 1, 'OK' => 2];
        $list = ($view === 'low' ? $rows->where('status', '!=', 'OK') : $rows)
            ->sortBy(fn ($r) => $rank[$r['status']])->values()->all();

        return [
            'description' => 'In stock is the level right now. Used, bought and wasted are for the chosen dates. Used is valued at today\'s prices.',
            'columns' => [
                $this->col('name', 'Ingredient'), $this->col('quantity', 'In stock', 'qty'), $this->col('unit', 'Unit'),
                $this->col('status', 'Status'), $this->col('value', 'Stock value', 'money'),
                $this->col('used', 'Used', 'qty'), $this->col('used_value', 'Used value', 'money'),
                $this->col('bought', 'Bought', 'qty'), $this->col('wasted', 'Wasted', 'qty'), $this->col('wasted_value', 'Wasted value', 'money'),
            ],
            'rows'   => $list,
            'totals' => $this->sumRows($list, ['value', 'used_value', 'wasted_value']), // quantities have different units
            'tiles'  => [
                $this->tile('Stock value', round($rows->sum('value'), 2), 'money', 'Right now'),
                $this->tile('Out of stock', $out, 'int', '', $out ? 'bad' : ''),
                $this->tile('Low', $low, 'int', '', $low ? 'bad' : ''),
                $this->tile('Used', round($rows->sum('used_value'), 2), 'money', 'In this period'),
                $this->tile('Wasted', round($rows->sum('wasted_value'), 2), 'money', 'In this period'),
            ],
            'chart' => $this->chart('group', 'Most used ingredients by value', $rows->sortByDesc('used_value')->values()->all(), 'used_value', 'money'),
        ];
    }

    // ── Shared data ──────────────────────────────────────────────────────────

    /** Paid orders of the period: `o` the order, `s` the sale that closed it. */
    private function paidOrders(Business $business, array $f): Builder
    {
        return DB::table('restaurant_orders as o')
            ->leftJoin('pos_sales as s', 's.id', '=', 'o.sale_id')
            ->where('o.business_id', $business->id)
            ->where('o.status', Order::STATUS_PAID)
            ->where(fn ($q) => $q->whereNull('s.id')->orWhere('s.status', '!=', Sale::STATUS_VOID))
            ->when($f['type'], fn ($q, $t) => $q->where('o.order_type', $t))
            ->whereRaw('COALESCE(s.sold_at, o.updated_at) >= ?', [$f['start']])
            ->whereRaw('COALESCE(s.sold_at, o.updated_at) < ?', [$f['end']]);
    }

    private function menuItems(Business $business): Builder
    {
        return DB::table('restaurant_menu_items as m')
            ->leftJoin('restaurant_menu_categories as c', 'c.id', '=', 'm.menu_category_id')
            ->where('m.business_id', $business->id)
            ->orderBy('m.name')
            ->select(['m.id', 'm.name', 'm.price', 'c.name as category']);
    }

    /**
     * What each dish sold and cost in the period.
     *
     * @return array<string, array{name: string, category: string, quantity: int, sales: float, known_sales: float, raw_cost: float, estimated: float}>
     */
    private function dishTotals(Business $business, array $f): array
    {
        $recipes = $this->recipeCosts($business);
        $lines   = $this->paidOrders($business, $f)
            ->join('restaurant_order_items as i', 'i.order_id', '=', 'o.id')
            ->whereNull('i.combo_parent_id') // a combo's dishes: counted in the combo
            ->leftJoin('restaurant_menu_items as m', 'm.id', '=', 'i.menu_item_id')
            ->leftJoin('restaurant_menu_categories as c', 'c.id', '=', 'm.menu_category_id')
            ->select([
                'i.menu_item_id', 'i.product_id', 'i.name', 'i.quantity', 'i.unit_price', 'i.food_cost', 'i.stock_allocations',
                'o.subtotal', 'o.discount_amount', 'm.name as menu_name', 'c.name as category',
            ]);

        $out = [];
        foreach ($lines->cursor() as $l) {
            $key = match (true) {
                (bool) $l->menu_item_id => "m{$l->menu_item_id}",
                (bool) $l->product_id   => "p{$l->product_id}",
                default                 => 'n' . mb_strtolower(trim((string) $l->name)),
            };
            $out[$key] ??= $this->blankDish($l->menu_name ?? $l->name, $l->category ?? ($l->product_id ? 'Packaged items' : 'No category'));

            $qty   = (int) $l->quantity;
            $sales = (float) $l->unit_price * $qty;
            if ((float) $l->subtotal > 0) {
                $sales *= 1 - min(1, (float) $l->discount_amount / (float) $l->subtotal); // its share of a bill discount
            }

            $recipe    = (float) ($recipes[(int) $l->menu_item_id]['cost'] ?? 0);
            $cost      = $l->food_cost !== null ? (float) $l->food_cost : $this->productCost($l->stock_allocations, $qty);
            $estimated = $cost === null && $recipe > 0;
            if ($estimated) {
                $cost = $recipe * $qty;
            }

            $out[$key]['quantity'] += $qty;
            $out[$key]['sales']    += $sales;
            if ($cost !== null) {
                $out[$key]['known_sales'] += $sales;
                $out[$key]['raw_cost']    += $cost;
                $out[$key]['estimated']   += $estimated ? $sales : 0;
            }
        }

        return $out;
    }

    /** A packaged product's cost, from the stock batches the line took. Null when any of it is unknown. */
    private function productCost(?string $allocations, int $qty): ?float
    {
        $rows = $allocations ? json_decode($allocations, true) : null;
        if (! is_array($rows)) {
            return null;
        }

        $cost = $covered = 0.0;
        foreach ($rows as $a) {
            if (! isset($a['unit_cost'])) {
                return null;
            }
            $covered += (float) ($a['quantity'] ?? 0);
            $cost    += (float) ($a['quantity'] ?? 0) * (float) $a['unit_cost'];
        }

        return $cost > 0 && $covered >= $qty ? $cost : null;
    }

    /** @return array<int, array{cost: float, unpriced: int}> menu item id => one plate at today's prices */
    private function recipeCosts(Business $business): array
    {
        return DB::table('restaurant_recipe_ingredients as r')
            ->join('restaurant_ingredients as g', 'g.id', '=', 'r.ingredient_id')
            ->where('g.business_id', $business->id)
            ->groupBy('r.menu_item_id')
            ->select('r.menu_item_id')
            ->selectRaw('SUM(r.quantity_required * g.cost_per_unit) as cost')
            ->selectRaw('SUM(CASE WHEN g.cost_per_unit > 0 THEN 0 ELSE 1 END) as unpriced')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->menu_item_id => ['cost' => (float) $r->cost, 'unpriced' => (int) $r->unpriced]])
            ->all();
    }

    private function blankDish(string $name, string $category): array
    {
        return ['name' => $name, 'category' => $category, 'quantity' => 0, 'sales' => 0.0, 'known_sales' => 0.0, 'raw_cost' => 0.0, 'estimated' => 0.0];
    }

    /** Food cost and profit of all dishes together, over the sales whose cost is known. */
    private function margin(array $dishes): array
    {
        $t = $this->sumRows($dishes, ['sales', 'known_sales', 'raw_cost', 'estimated']);

        return [
            'sales'     => $t['sales'],
            'known'     => $t['known_sales'],
            'estimated' => $t['estimated'],
            'profit'    => $t['known_sales'] > 0 ? round($t['known_sales'] - $t['raw_cost'], 2) : null,
            'pct'       => $t['known_sales'] > 0 ? round($t['raw_cost'] / $t['known_sales'] * 100, 1) : null,
        ];
    }

    private function marginTiles(array $margin, float $target): array
    {
        return [
            $this->tile('Food cost', $margin['pct'], 'pct', "Limit {$this->num($target)}%", $margin['pct'] !== null && $margin['pct'] > $target ? 'bad' : ''),
            $this->tile('Gross profit', $margin['profit'], 'money', 'Dish sales minus food cost'),
        ];
    }

    /** How complete the profit figures are, in words. */
    private function costNote(array $m): string
    {
        if ($m['sales'] <= 0) {
            return '';
        }
        if ($m['known'] <= 0) {
            return 'No food cost is known for these sales. Add recipes and ingredient prices to see profit.';
        }

        $notes   = [];
        $covered = $this->pct($m['known'], $m['sales']);
        if ($covered < 100) {
            $notes[] = "Food cost and profit cover {$this->num($covered)}% of dish sales. The rest has no recipe or no ingredient prices.";
        } elseif ($m['estimated'] > 0) {
            $notes[] = 'Food cost and profit cover all dish sales.';
        }
        if ($m['estimated'] > 0) {
            $share   = $this->pct($m['estimated'], $m['known']);
            $which   = $share >= 100 ? 'These are' : "{$this->num($share)}% of this is";
            $notes[] = "{$which} estimated from today's ingredient prices, because the cost was not saved when the dishes were sold.";
        }

        return implode(' ', $notes);
    }

    // ── Small helpers ────────────────────────────────────────────────────────

    /** Adds cost, profit and margin. Unknown cost gives null, never 100% profit. */
    private function withMargin(array $r): array
    {
        $known  = $r['known_sales'] > 0;
        $profit = $r['known_sales'] - $r['raw_cost'];

        return [
            'sales'  => round($r['sales'], 2),
            'cost'   => $known ? round($r['raw_cost'], 2) : null,
            'profit' => $known ? round($profit, 2) : null,
            'margin' => $known ? round($profit / $r['known_sales'] * 100, 1) : null,
        ] + $r;
    }

    private function withAverage(array $r): array
    {
        $r = array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $r);

        return $r + ['average' => $r['orders'] ? round($r['total'] / $r['orders'], 2) : 0.0];
    }

    private function sumRows(array $rows, array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $sum     = array_sum(array_column($rows, $k));
            $out[$k] = is_float($sum) ? round($sum, 4) : $sum;
        }

        return $out;
    }

    /** One zero row per day, so closed days show as gaps instead of vanishing. */
    private function emptyDays(array $f, array $blank): array
    {
        $rows = [];
        $end  = CarbonImmutable::parse($f['to']);
        for ($d = CarbonImmutable::parse($f['from']); $d <= $end; $d = $d->addDay()) {
            $rows[$d->toDateString()] = ['name' => $d->toDateString()] + $blank;
        }

        return $rows;
    }

    private function hourLabel(int $h): string
    {
        return ($h % 12 ?: 12) . ($h < 12 ? ' AM' : ' PM');
    }

    /** The method saved on the order; older payments only have the sale's, where a transfer is also "card". */
    private function paidBy(object $row): ?string
    {
        return $row->paid_by ?? ($row->payment_method === Sale::PAYMENT_CARD ? 'card_or_transfer' : $row->payment_method);
    }

    private function methodLabel(?string $method): string
    {
        return match ($method) {
            null, ''           => 'Not recorded',
            'app'              => 'Delivery app',
            default            => ucfirst(str_replace('_', ' ', $method)),
        };
    }

    /** kind "time": every point in order; "group": the ten biggest, as given. */
    private function chart(string $kind, string $title, array $rows, string $key, string $type, bool $days = false): ?array
    {
        if ($kind === 'group') {
            $rows = array_slice(array_values(array_filter($rows, fn ($r) => ($r[$key] ?? 0) > 0)), 0, 10);
        }

        return $rows === [] ? null : [
            'kind'   => $kind,
            'title'  => $title,
            'type'   => $type,
            'points' => array_map(fn ($r) => [
                'label' => $days ? CarbonImmutable::parse($r['name'])->format('M j') : $r['name'],
                'value' => $r[$key],
            ], $rows),
        ];
    }

    private function col(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }

    private function tile(string $label, mixed $value, string $type, string $sub = '', string $tone = ''): array
    {
        return ['label' => $label, 'value' => $value, 'type' => $type, 'sub' => $sub, 'tone' => $tone];
    }

    private function pct(float $part, float $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }

    private function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
    }

    private function local(string $at, string $tz): CarbonImmutable
    {
        return CarbonImmutable::parse($at, config('app.timezone'))->setTimezone($tz);
    }

    /** The business's own timezone, else the till's, else the app's. */
    public function timezone(Business $business, ?string $till): string
    {
        $known = \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC);
        foreach ([$business->getSetting('business.timezone', ''), $till] as $tz) {
            if (is_string($tz) && in_array(trim($tz), $known, true)) {
                return trim($tz);
            }
        }

        return (string) config('app.timezone');
    }
}
