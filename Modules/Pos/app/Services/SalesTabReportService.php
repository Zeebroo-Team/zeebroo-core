<?php

namespace Modules\Pos\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Customer;
use Modules\Pos\Models\CustomerCategory;
use Modules\Pos\Models\CustomerSubscription;
use Modules\Pos\Models\InstallmentPlan;
use Modules\Pos\Models\ProductRental;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\SaleCheque;
use Modules\Pos\Models\SaleItem;
use Modules\Pos\Models\SaleRevert;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Services\InvoiceService;
use Modules\Sales\Services\QuotationService;
use Modules\Sales\Services\SalesOrderService;

/**
 * Sales → Report (desktop): one report per Sales tab, previewed in a window and
 * saved as PDF / CSV. Every report is built the same way so the window and the
 * exports can draw any of them:
 *
 *   columns  [{key, label, type}]   type: text, date, datetime, money, int, qty, pct
 *   rows     [{key: value}]         raw values (numbers stay numbers for CSV)
 *   totals   {key: value}           the Total row
 *   tiles    [{label, value, type, sub?, tone?}]
 *   chart    {title, type, points: [{label, value}]} | null
 *   options  [{key, label, choices: [[value, label]]}]  the report's own filters
 *
 * Filters reuse the services behind each tab, so a report shows what its tab shows.
 */
class SalesTabReportService
{
    /** key => [title, what one row is] */
    public const REPORTS = [
        'transactions'  => ['Transactions', 'One row per sale.'],
        'history'       => ['Daily sales summary', 'One row per day with sales.'],
        'credits'       => ['Pending credits', 'Credit sales not paid in full, one row per bill.'],
        'quotations'    => ['Quotations', 'One row per quotation.'],
        'invoices'      => ['Invoices', 'One row per invoice.'],
        'orders'        => ['Sales orders', 'One row per order.'],
        'subscriptions' => ['Recurring sales', 'One row per subscription.'],
        'rentals'       => ['Rentals', 'One row per rental.'],
        'reverts'       => ['Reverted bills', 'One row per bill reverted.'],
        'cheques'       => ['Cheques', 'One row per customer cheque.'],
        'installments'  => ['Installment plans', 'One row per plan.'],
        // Customers window: every customer, and one customer's statement (needs customer_id)
        'customers'     => ['Customers', 'One row per customer.'],
        'customer'      => ['Customer statement', 'One line per bill, payment or return.'],
    ];

    /** Customer report views that show another report for that one customer. */
    private const SUB_TITLES = ['warranty' => ['Warranty', 'One row per item under warranty.']];

    /**
     * The report views each tab's window lists in its sidebar: the plain list first,
     * then the same rows grouped. key => [label, hint, icon, group column | null,
     * count label, extra non-money columns to add up]. A group column written
     * "month:col" groups by the month of that date column.
     */
    public const VIEWS = [
        'transactions' => [
            'list'     => ['All sales',   'Every bill, one row each',  'fa-receipt',          null,              'Bills', []],
            'detail'     => ['In detail', 'Every bill with its items', 'fa-list-ul', 'detail', 'Bills', []],
            'day'      => ['By day',      'Sales per day',             'fa-calendar-day',     'day:sold_at',     'Bills', ['items']],
            'month'    => ['By month',    'Sales per month',           'fa-calendar-days',    'month:sold_at',   'Bills', ['items']],
            'customer' => ['By customer', 'What each customer bought', 'fa-user',             'customer',        'Bills', ['items']],
            'payment'  => ['By payment',  'Cash, card, credit...',     'fa-wallet',           'payment',         'Bills', ['items']],
            'channel'  => ['By channel',  'POS or online',             'fa-store',            'channel',         'Bills', ['items']],
            'status'   => ['By status',   'Completed or reverted',     'fa-circle-check',     'status',          'Bills', ['items']],
        ],
        'history' => [
            'list'  => ['By day',   'One row per day with sales', 'fa-calendar-day',  null,          'Days', []],
            'detail'  => ['In detail', 'Each day with its bills', 'fa-list-ul', 'detail', 'Days', []],
            'week'  => ['By week',  'Sales per week',             'fa-calendar-week', 'week:day',    'Days', ['sales', 'completed', 'reverted']],
            'month' => ['By month', 'Sales per month',            'fa-calendar-days', 'month:day',   'Days', ['sales', 'completed', 'reverted']],
        ],
        'credits' => [
            'list'     => ['All credit bills', 'Every unpaid bill',        'fa-file-invoice-dollar', null,              'Bills', []],
            'detail'     => ['In detail', 'Each bill with items, payments', 'fa-list-ul', 'detail', 'Bills', []],
            'customer' => ['By customer',      'What each customer owes',  'fa-user',                'customer',        'Bills', []],
            'status'   => ['By status',        'Overdue, due soon...',     'fa-clock',               'status',          'Bills', []],
            'month'    => ['By month',         'Credit given per month',   'fa-calendar-days',       'month:sold_at',   'Bills', []],
        ],
        'quotations' => [
            'list'     => ['All quotations', 'Every quote',             'fa-file-lines',    null,           'Quotes', []],
            'detail'     => ['In detail', 'Every quote with its items', 'fa-list-ul', 'detail', 'Quotes', []],
            'customer' => ['By customer',    'Quotes per customer',     'fa-user',          'customer',     'Quotes', []],
            'status'   => ['By status',      'Draft, sent, accepted...', 'fa-circle-check', 'status',       'Quotes', []],
            'month'    => ['By month',       'Quotes per month',        'fa-calendar-days', 'month:date',   'Quotes', []],
        ],
        'invoices' => [
            'list'     => ['All invoices', 'Every invoice',           'fa-file-invoice',  null,            'Invoices', []],
            'detail'     => ['In detail', 'Every invoice with its items', 'fa-list-ul', 'detail', 'Invoices', []],
            'customer' => ['By customer',  'Invoices per customer',   'fa-user',          'customer',      'Invoices', []],
            'status'   => ['By status',    'Paid, overdue...',        'fa-circle-check',  'status',        'Invoices', []],
            'payment'  => ['By payment',   'How invoices were paid',  'fa-wallet',        'payment',       'Invoices', []],
            'month'    => ['By month',     'Invoiced per month',      'fa-calendar-days', 'month:issued',  'Invoices', []],
        ],
        'orders' => [
            'list'     => ['All orders',  'Every sales order',     'fa-clipboard-list', null,          'Orders', []],
            'detail'     => ['In detail', 'Every order with its items', 'fa-list-ul', 'detail', 'Orders', []],
            'customer' => ['By customer', 'Orders per customer',   'fa-user',           'customer',    'Orders', []],
            'status'   => ['By status',   'Pending, completed...', 'fa-circle-check',   'status',      'Orders', []],
            'month'    => ['By month',    'Orders per month',      'fa-calendar-days',  'month:date',  'Orders', []],
        ],
        'subscriptions' => [
            'list'     => ['All subscriptions', 'Every recurring sale',     'fa-repeat',        null,        'Subscriptions', []],
            'detail'     => ['In detail', 'Every subscription in full', 'fa-list-ul', 'detail', 'Subscriptions', []],
            'customer' => ['By customer',       'Subscriptions per customer', 'fa-user',        'customer',  'Subscriptions', []],
            'product'  => ['By product',        'What is subscribed to',    'fa-box',           'product',   'Subscriptions', []],
            'period'   => ['By billing period', 'Weekly, monthly...',       'fa-calendar-days', 'period',    'Subscriptions', []],
            'status'   => ['By status',         'Active, paused...',        'fa-circle-check',  'status',    'Subscriptions', []],
        ],
        'rentals' => [
            'list'     => ['All rentals', 'Every rental',          'fa-key',            null,            'Rentals', []],
            'detail'     => ['In detail', 'Every rental in full', 'fa-list-ul', 'detail', 'Rentals', []],
            'product'  => ['By product',  'Rentals per item',      'fa-box',            'product',       'Rentals', ['days']],
            'customer' => ['By customer', 'Rentals per customer',  'fa-user',           'customer',      'Rentals', ['days']],
            'status'   => ['By status',   'Out, overdue, returned', 'fa-circle-check',  'status',        'Rentals', ['days']],
            'month'    => ['By month',    'Rentals per month',     'fa-calendar-days',  'month:rented',  'Rentals', ['days']],
        ],
        'reverts' => [
            'list'     => ['All reverted bills', 'Every bill undone',      'fa-rotate-left',    null,                'Bills', []],
            'detail'     => ['In detail', 'Each bill with the items undone', 'fa-list-ul', 'detail', 'Bills', []],
            'reason'   => ['By reason',          'Why bills were undone',  'fa-comment',        'reason',            'Bills', ['stock_qty']],
            'customer' => ['By customer',        'Reverts per customer',   'fa-user',           'customer',          'Bills', ['stock_qty']],
            'by'       => ['By staff',           'Who reverted them',      'fa-id-badge',       'by',                'Bills', ['stock_qty']],
            'month'    => ['By month',           'Reverts per month',      'fa-calendar-days',  'month:reverted_at', 'Bills', ['stock_qty']],
        ],
        'cheques' => [
            'list'     => ['All cheques', 'Every customer cheque', 'fa-money-check',   null,                'Cheques', []],
            'detail'     => ['In detail', 'Every cheque in full', 'fa-list-ul', 'detail', 'Cheques', []],
            'bank'     => ['By bank',     'Cheques per bank',      'fa-building-columns', 'bank',           'Cheques', []],
            'customer' => ['By customer', 'Cheques per customer',  'fa-user',          'customer',          'Cheques', []],
            'status'   => ['By status',   'Due, claimed, bounced', 'fa-circle-check',  'status',            'Cheques', []],
            'month'    => ['By month',    'By cheque date month',  'fa-calendar-days', 'month:cheque_date', 'Cheques', []],
        ],
        'installments' => [
            'list'     => ['All plans',   'Every installment plan', 'fa-calendar-days', null,          'Plans', []],
            'detail'     => ['In detail', 'Schedule and payments per plan', 'fa-list-ul', 'detail', 'Plans', []],
            'customer' => ['By customer', 'Balance per customer',   'fa-user',          'customer',    'Plans', []],
            'product'  => ['By product',  'Plans per product',      'fa-box',           'product',     'Plans', []],
            'status'   => ['By status',   'Active, overdue...',     'fa-circle-check',  'status',      'Plans', []],
            'month'    => ['By month',    'Plans sold per month',   'fa-calendar-week', 'month:sold',  'Plans', []],
        ],
        'customers' => [
            'list'     => ['All customers', 'Top buyers first',            'fa-users',      null,          'Customers', []],
            'detail'   => ['In detail',     'Each customer in full',       'fa-list-ul',    'detail',      'Customers', []],
            'category' => ['By category',   'Customers per category',      'fa-tags',       'category',    'Customers', ['bills']],
            'type'     => ['Retail / wholesale', 'Customers per type',     'fa-store',      'type',        'Customers', ['bills']],
            'month'    => ['New per month', 'Customers who joined',        'fa-user-plus',  'month:since', 'Customers', ['bills']],
        ],
        // One customer: "sub:<report>" views are that tab's report for this customer only
        'customer' => [
            'list'          => ['Statement',        'Bills, payments and balance', 'fa-file-invoice-dollar', null,                 'Lines', []],
            'detail'        => ['Bills in detail',  'Every bill with its items',   'fa-list-ul',             'detail',             'Bills', []],
            'sales'         => ['Bills',            'Every bill',                  'fa-receipt',             'sub:transactions',   'Bills', []],
            'credit'        => ['Credit / due',     'Unpaid credit bills',         'fa-hand-holding-dollar', 'sub:credits',        'Bills', []],
            'installments'  => ['Installments',     'Plans, schedule, payments',   'fa-calendar-check',      'sub:installments',   'Plans', []],
            'rentals'       => ['Rentals',          'Items rented',                'fa-key',                 'sub:rentals',        'Rentals', []],
            'cheques'       => ['Cheques',          'Cheques given',               'fa-money-check',         'sub:cheques',        'Cheques', []],
            'subscriptions' => ['Recurring sales',  'Subscriptions',               'fa-repeat',              'sub:subscriptions',  'Subscriptions', []],
            'invoices'      => ['Invoices',         'Every invoice',               'fa-file-invoice',        'sub:invoices',       'Invoices', []],
            'quotations'    => ['Quotations',       'Every quote',                 'fa-file-lines',          'sub:quotations',     'Quotes', []],
            'warranty'      => ['Warranty',         'Items under warranty',        'fa-shield-halved',       'sub:warranty',       'Items', []],
        ],
    ];

    /** A report holds at most this many rows (the rest are left out and the report says so). */
    public const MAX_ROWS = 5000;

    /** "In detail" draws each record in full, so it holds fewer of them. */
    public const MAX_RECORDS = 300;

    private const SALE_PAYMENTS = [
        'cash' => 'Cash', 'card' => 'Card', 'credit' => 'Credit', 'cheque' => 'Cheque', 'installment' => 'Installment',
    ];

    public function __construct(
        private readonly SaleService $sales,
        private readonly SaleChequeService $cheques,
        private readonly SaleRevertService $reverts,
        private readonly PosInstallmentService $installments,
        private readonly CustomerSubscriptionService $subscriptions,
        private readonly ProductRentalService $rentals,
        private readonly QuotationService $quotations,
        private readonly InvoiceService $invoices,
        private readonly SalesOrderService $orders,
        private readonly SalesTabReportRecordService $records,
    ) {}

    /**
     * @param  array{from?: ?string, to?: ?string, q?: ?string, status?: ?string, payment_method?: ?string,
     *               channel?: ?string, date_field?: ?string, validity?: ?string, period?: ?string,
     *               reason?: ?string, due?: ?string}  $filters
     */
    public function report(Business $business, string $key, array $filters): array
    {
        $f = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $filters);
        $f['from'] = $f['from'] ?? null ?: null;
        $f['to']   = $f['to'] ?? null ?: null;
        $f['q']    = $f['q'] ?? null ?: null;

        $views = self::VIEWS[$key];
        $view = isset($views[$f['view'] ?? '']) ? $f['view'] : array_key_first($views);
        $mode = $views[$view][3];
        $source = $this->source($key, $mode);

        // One customer's report: every view is limited to that customer
        $customer = null;
        if ($key === 'customer') {
            $customer = Customer::query()->where('business_id', $business->id)->find((int) ($f['customer_id'] ?? 0));
            abort_if($customer === null, 404, 'This customer was not found. It may have been deleted.');
            $f['customer_id'] = $customer->id;
        } else {
            unset($f['customer_id']);
        }

        $report = match ($source) {
            'customers'     => $this->customersReport($business, $f),
            'customer'      => $this->statementReport($business, $f, $customer),
            'warranty'      => $this->warrantyReport($business, $f),
            'transactions'  => $this->transactions($business, $f),
            'history'       => $this->history($business, $f),
            'credits'       => $this->credits($business, $f),
            'quotations'    => $this->quotationsReport($business, $f),
            'invoices'      => $this->invoicesReport($business, $f),
            'orders'        => $this->ordersReport($business, $f),
            'subscriptions' => $this->subscriptionsReport($business, $f),
            'rentals'       => $this->rentalsReport($business, $f),
            'reverts'       => $this->revertsReport($business, $f),
            'cheques'       => $this->chequesReport($business, $f),
            'installments'  => $this->installmentsReport($business, $f),
        };

        [$title, $per] = self::REPORTS[$key];
        if ($customer) {
            $title = $customer->name;
            $per = $source === 'customer' ? $per : (self::REPORTS[$source] ?? self::SUB_TITLES[$source])[1];
        }
        $truncated = count($report['rows']) > self::MAX_ROWS;
        if ($truncated) {
            $report['rows'] = array_slice($report['rows'], 0, self::MAX_ROWS);
        }
        $models = collect($report['models'] ?? []);
        unset($report['models']);

        // The tab's views: the list, every record in full, or the rows grouped (by customer, status, month...)
        if ($mode === 'detail') {
            $report['records'] = $this->records->records($business, $source, $models->take(self::MAX_RECORDS)->values(), $this->saleFilters($f));
            $report['records_truncated'] = $models->count() > self::MAX_RECORDS;
            $per = 'Every ' . strtolower(rtrim($views[$view][4], 's')) . ' in full.';
            if ($report['records_truncated']) {
                $per .= ' Only the first ' . self::MAX_RECORDS . ' are shown here; pick a shorter period or a filter for the rest.';
            }
        } elseif ($mode !== null && ! str_starts_with($mode, 'sub:')) {
            $report = $this->groupView($report, $views[$view]);
            $per = '';
        }
        unset($f['view']);

        $report = [
            'report'      => $key,
            'title'       => $customer ? $title . ' - ' . $views[$view][0] : ($view === array_key_first($views) ? $title : $title . ' - ' . $views[$view][0]),
            'customer'    => $customer ? ['id' => $customer->id, 'name' => $customer->name] : null,
            'view'        => $view,
            'view_label'  => $views[$view][0],
            'views'       => array_map(fn ($v, $k) => ['key' => $k, 'label' => $v[0], 'hint' => $v[1], 'icon' => $v[2]], $views, array_keys($views)),
            'description' => trim($per . ' ' . ($report['note'] ?? '')),
            'filters'     => array_filter($f, fn ($v) => $v !== null && $v !== '' && $v !== 'all'),
            'truncated'   => $truncated,
        ] + $report + ['chart' => null, 'options' => []];
        unset($report['note']);
        $report['filter_line'] = $this->filterLine($report);

        return $report;
    }

    /**
     * Which report builds the rows: the report itself, or for one customer the tab
     * report the view names ("sub:installments"); the statement and the bills in
     * detail are that customer's bills.
     */
    private function source(string $key, ?string $mode): string
    {
        if ($key !== 'customer') {
            return $key;
        }

        return match (true) {
            is_string($mode) && str_starts_with($mode, 'sub:') => substr($mode, 4),
            $mode === 'detail' => 'transactions',
            default            => 'customer',
        };
    }

    /** One record in full (the row the user clicked), with the same filters for History's day. */
    public function record(Business $business, string $key, string $id, array $filters): ?array
    {
        $views = self::VIEWS[$key] ?? [];
        $kind = $this->source($key, ($views[$filters['view'] ?? ''] ?? reset($views) ?: [3 => null])[3]);
        // Statement lines and warranty items open the bill they belong to
        $key = in_array($kind, ['customer', 'warranty'], true) ? 'transactions' : $kind;
        $model = $this->records->find($business, $key, $id);
        if ($model === null) {
            return null;
        }
        $f = $filters + ['q' => null, 'from' => null, 'to' => null];

        return $this->records->records($business, $key, collect([$model]), $this->saleFilters($f))[0] ?? null;
    }

    // ── Reports ─────────────────────────────────────────────────────────

    private function transactions(Business $business, array $f): array
    {
        $query = $business->sales()
            ->with(['customer:id,name,phone', 'cheque:id,pos_sale_id,status', 'user:id,name', 'branch:id,name'])
            ->withCount('items')
            ->addSelect(['items_cost' => SaleItem::query()
                ->selectRaw('COALESCE(SUM(unit_cost * quantity), 0)')
                ->whereColumn('pos_sale_items.pos_sale_id', 'pos_sales.id')]);
        $this->sales->applyIndexFilters($query, $this->saleFilters($f));
        $this->forCustomer($query, $f);
        $sales = $query->orderByDesc('sold_at')->orderByDesc('id')->limit(self::MAX_ROWS + 1)->get();

        $rows = $sales->map(function (Sale $s) {
            $void = $s->status === Sale::STATUS_VOID;
            $cost = round((float) $s->items_cost, 2);

            return [
                '_id'         => $s->id,
                'sale_number' => $s->sale_number,
                'sold_at'     => $s->sold_at?->format('Y-m-d H:i'),
                'customer'    => $s->customer?->name ?? 'Walk-in',
                'phone'       => $s->customer?->phone,
                'channel'     => $s->channel === Sale::CHANNEL_ONLINE ? 'Online' : 'POS',
                'payment'     => $this->paymentLabel($s->payment_method),
                'status'      => $void ? 'Reverted' : 'Completed',
                'items'       => (int) $s->items_count,
                'subtotal'    => round((float) $s->subtotal, 2),
                'discount'    => round((float) $s->discount_amount + (float) $s->coupon_discount, 2),
                'gift_card'   => round((float) $s->gift_card_amount, 2),
                'total'       => round((float) $s->total, 2),
                'paid'        => round((float) $s->amount_paid, 2),
                'due'         => $s->payment_method === Sale::PAYMENT_CREDIT && ! $void ? $s->creditDue() : null,
                'cost'        => $void ? null : $cost,
                'profit'      => $void ? null : round((float) $s->total - $cost, 2),
                'branch'      => $s->branch?->name,
                'sold_by'     => $s->user?->name,
                'offline_ref' => $s->offline_ref,
                'notes'       => $s->notes,
            ];
        })->all();

        $done = array_values(array_filter($rows, fn ($r) => $r['status'] === 'Completed'));
        $revenue = $this->sum($done, 'total');
        $profit = $this->sum($done, 'profit');
        $voidCount = count($rows) - count($done);

        return [
            'note'    => 'Money totals count completed sales only.',
            'columns' => [
                $this->col('sale_number', 'Sale #'), $this->col('sold_at', 'Date', 'datetime'), $this->col('customer', 'Customer'),
                $this->more('phone', 'Phone'), $this->col('channel', 'Channel'), $this->col('payment', 'Payment'), $this->col('status', 'Status'),
                $this->col('items', 'Items', 'int'), $this->more('subtotal', 'Subtotal', 'money'), $this->more('discount', 'Discount', 'money'),
                $this->more('gift_card', 'Gift card', 'money'), $this->col('total', 'Total', 'money'), $this->more('paid', 'Paid', 'money'),
                $this->more('due', 'Credit due', 'money'), $this->col('cost', 'Cost', 'money'), $this->col('profit', 'Profit', 'money'),
                $this->more('branch', 'Branch'), $this->more('sold_by', 'Sold by'), $this->more('offline_ref', 'Offline ref'), $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $sales->take(self::MAX_ROWS),
            'totals'  => [
                'items' => array_sum(array_column($rows, 'items')), 'subtotal' => $this->sum($done, 'subtotal'), 'discount' => $this->sum($done, 'discount'),
                'gift_card' => $this->sum($done, 'gift_card'), 'total' => $revenue, 'paid' => $this->sum($done, 'paid'), 'due' => $this->sum($done, 'due'),
                'cost' => $this->sum($done, 'cost'), 'profit' => $profit,
            ],
            'tiles'   => [
                $this->tile('Sales', count($done), 'int', $voidCount ? "{$voidCount} reverted" : ''),
                $this->tile('Revenue', $revenue, 'money'),
                $this->tile('Profit', $profit, 'money', '', $profit < 0 ? 'bad' : 'good'),
                $this->tile('Margin', $revenue > 0 ? round($profit / $revenue * 100, 1) : 0, 'pct'),
                $this->tile('Average sale', count($done) ? round($revenue / count($done), 2) : 0, 'money'),
            ],
            'chart'   => $this->timeChart('Revenue', $done, 'sold_at', 'total'),
            'options' => [
                $this->opt('status', 'Status', ['completed' => 'Completed', 'void' => 'Reverted'], 'Any status'),
                $this->opt('payment_method', 'Payment', self::SALE_PAYMENTS, 'All payments'),
                $this->opt('channel', 'Channel', [Sale::CHANNEL_RETAIL => 'POS', Sale::CHANNEL_ONLINE => 'Online'], 'All channels'),
            ],
        ];
    }

    private function history(Business $business, array $f): array
    {
        $query = $business->sales();
        $this->sales->applyIndexFilters($query, $this->saleFilters($f));
        $cost = '(SELECT COALESCE(SUM(unit_cost * quantity), 0) FROM pos_sale_items WHERE pos_sale_items.pos_sale_id = pos_sales.id)';
        $days = $query->toBase()
            ->selectRaw("DATE(sold_at) as day, COUNT(*) as sales,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as reverted,
                SUM(CASE WHEN status = ? THEN total ELSE 0 END) as revenue,
                SUM(CASE WHEN status = ? THEN {$cost} ELSE 0 END) as cost",
                [Sale::STATUS_COMPLETED, Sale::STATUS_VOID, Sale::STATUS_COMPLETED, Sale::STATUS_COMPLETED])
            ->groupBy('day')->orderByDesc('day')->get();

        $rows = $days->map(fn ($d) => [
            '_id'       => (string) $d->day,
            'day'       => (string) $d->day,
            'sales'     => (int) $d->sales,
            'completed' => (int) $d->completed,
            'reverted'  => (int) $d->reverted,
            'revenue'   => round((float) $d->revenue, 2),
            'cost'      => round((float) $d->cost, 2),
            'profit'    => round((float) $d->revenue - (float) $d->cost, 2),
            'average'   => (int) $d->completed ? round((float) $d->revenue / (int) $d->completed, 2) : null,
        ])->all();

        $completed = array_sum(array_column($rows, 'completed'));
        $revenue = $this->sum($rows, 'revenue');
        $profit = $this->sum($rows, 'profit');

        return [
            'note'    => 'Money counts completed sales only.',
            'columns' => [
                $this->col('day', 'Date', 'date'), $this->col('sales', 'Bills', 'int'), $this->col('completed', 'Completed', 'int'),
                $this->col('reverted', 'Reverted', 'int'), $this->col('revenue', 'Revenue', 'money'), $this->col('cost', 'Cost', 'money'),
                $this->col('profit', 'Profit', 'money'), $this->col('average', 'Average sale', 'money'),
            ],
            'rows'    => $rows,
            'models'  => collect(array_column($rows, 'day')),
            'totals'  => [
                'sales' => array_sum(array_column($rows, 'sales')), 'completed' => $completed, 'reverted' => array_sum(array_column($rows, 'reverted')),
                'revenue' => $revenue, 'cost' => $this->sum($rows, 'cost'), 'profit' => $profit,
                'average' => $completed ? round($revenue / $completed, 2) : null,
            ],
            'tiles'   => [
                $this->tile('Days with sales', count($rows), 'int'),
                $this->tile('Revenue', $revenue, 'money', count($rows) ? 'avg ' . number_format($revenue / count($rows), 2) . ' a day' : ''),
                $this->tile('Profit', $profit, 'money', '', $profit < 0 ? 'bad' : 'good'),
                $this->tile('Completed sales', $completed, 'int'),
                $this->tile('Best day', $rows ? max(array_column($rows, 'revenue')) : 0, 'money'),
            ],
            'chart'   => $this->timeChart('Revenue', $rows, 'day', 'revenue'),
            'options' => [
                $this->opt('payment_method', 'Payment', self::SALE_PAYMENTS, 'All payments'),
                $this->opt('channel', 'Channel', [Sale::CHANNEL_RETAIL => 'POS', Sale::CHANNEL_ONLINE => 'Online'], 'All channels'),
            ],
        ];
    }

    private function credits(Business $business, array $f): array
    {
        $query = $business->sales()
            ->where('payment_method', Sale::PAYMENT_CREDIT)
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereRaw('total - amount_paid > 0.005')
            ->with(['customer:id,name,phone', 'user:id,name', 'branch:id,name'])
            ->withCount('items');
        $this->dateRange($query, 'sold_at', $f);
        $this->forCustomer($query, $f);
        if ($f['q']) {
            $like = $this->like($f['q']);
            $query->where(fn ($w) => $w->where('sale_number', 'like', $like)->orWhere('offline_ref', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
        }
        $today = now()->startOfDay();
        $soon = now()->addDays(7)->toDateString();
        $sales = $query->orderBy('sold_at')->get()->filter(function (Sale $s) use ($f, $today, $soon) {
            return match ($f['due'] ?? null) {
                'overdue' => $s->isCreditOverdue(),
                'soon'    => ! $s->isCreditOverdue() && $s->credit_due_date && $s->credit_due_date->gte($today) && $s->credit_due_date->toDateString() <= $soon,
                default   => true,
            };
        });

        $rows = $sales->map(function (Sale $s) use ($today) {
            $overdue = $s->isCreditOverdue();

            return [
                '_id'         => $s->id,
                'sale_number' => $s->sale_number,
                'sold_at'     => $s->sold_at?->format('Y-m-d'),
                'customer'    => $s->customer?->name ?? 'Walk-in',
                'phone'       => $s->customer?->phone,
                'items'       => (int) $s->items_count,
                'due_date'    => $s->credit_due_date?->format('Y-m-d'),
                'total'       => round((float) $s->total, 2),
                'paid'        => round((float) $s->amount_paid, 2),
                'due'         => $s->creditDue(),
                'days_late'   => $overdue ? (int) $s->credit_due_date->diffInDays($today) : null,
                'status'      => $overdue ? 'Overdue' : 'Open',
                'branch'      => $s->branch?->name,
                'sold_by'     => $s->user?->name,
                'notes'       => $s->notes,
            ];
        })->values()->all();

        $owed = $this->sum($rows, 'due');
        $late = array_values(array_filter($rows, fn ($r) => $r['status'] === 'Overdue'));
        $byCustomer = collect($rows)->groupBy('customer')->map(fn ($g, $name) => ['label' => (string) $name, 'value' => round($g->sum('due'), 2)])
            ->sortByDesc('value')->take(10)->values()->all();

        return [
            'columns' => [
                $this->col('sale_number', 'Sale #'), $this->col('sold_at', 'Date', 'date'), $this->col('customer', 'Customer'),
                $this->col('phone', 'Phone'), $this->more('items', 'Items', 'int'), $this->col('due_date', 'Due date', 'date'), $this->col('total', 'Total', 'money'),
                $this->col('paid', 'Paid', 'money'), $this->col('due', 'Due', 'money'), $this->col('days_late', 'Days late', 'int'),
                $this->col('status', 'Status'), $this->more('branch', 'Branch'), $this->more('sold_by', 'Sold by'), $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $sales->values(),
            'totals'  => ['total' => $this->sum($rows, 'total'), 'paid' => $this->sum($rows, 'paid'), 'due' => $owed],
            'tiles'   => [
                $this->tile('Customers', count(array_unique(array_column($rows, 'customer'))), 'int', count($rows) . ' bills'),
                $this->tile('Outstanding', $owed, 'money'),
                $this->tile('Overdue', $this->sum($late, 'due'), 'money', count($late) . ' bills', $late ? 'bad' : 'good'),
            ],
            'chart'   => $byCustomer ? ['title' => 'Owed per customer (top 10)', 'type' => 'money', 'kind' => 'bars', 'points' => $byCustomer] : null,
            'options' => [$this->opt('due', 'Due', ['overdue' => 'Overdue only', 'soon' => 'Due in 7 days'], 'All credits')],
        ];
    }

    private function quotationsReport(Business $business, array $f): array
    {
        $list = $this->quotations->listForBusiness($business, $f['q'], $f['status'] ?? null, $this->customerId($f), [
            'date_from' => $f['from'], 'date_to' => $f['to'], 'validity' => $f['validity'] ?? null,
        ]);
        $list = EloquentCollection::make($list->all())->loadCount('items');
        $rows = $list->map(fn (Quotation $q) => [
            '_id'         => $q->id,
            'number'      => $q->quote_number,
            'customer'    => $q->customer?->name ?? 'Walk-in',
            'phone'       => $q->customer?->phone,
            'reference'   => $q->reference,
            'date'        => $q->quote_date?->toDateString(),
            'valid_until' => $q->expiry_date?->toDateString(),
            'status'      => $q->statusLabel(),
            'items'       => (int) $q->items_count,
            'subtotal'    => round((float) $q->subtotal, 2),
            'discount'    => round((float) $q->discount_amount, 2),
            'tax'         => round((float) $q->tax_amount, 2),
            'total'       => round((float) $q->total, 2),
            'prepared_by' => $q->prepared_by_name,
            'sent_at'     => $q->sent_at?->format('Y-m-d H:i'),
            'notes'       => $q->notes,
        ])->values()->all();

        $won = array_values(array_filter($rows, fn ($r) => in_array($r['status'], ['Accepted', 'Approved'], true)));
        $decided = count(array_filter($rows, fn ($r) => in_array($r['status'], ['Accepted', 'Approved', 'Rejected'], true)));

        return [
            'columns' => [
                $this->col('number', 'Quote #'), $this->col('customer', 'Customer'), $this->more('phone', 'Phone'), $this->more('reference', 'Reference'),
                $this->col('date', 'Date', 'date'), $this->col('valid_until', 'Valid until', 'date'), $this->col('status', 'Status'),
                $this->col('items', 'Items', 'int'), $this->more('subtotal', 'Subtotal', 'money'), $this->more('discount', 'Discount', 'money'),
                $this->more('tax', 'Tax', 'money'), $this->col('total', 'Amount', 'money'), $this->more('prepared_by', 'Prepared by'),
                $this->more('sent_at', 'Sent', 'datetime'), $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $list->values(),
            'totals'  => [
                'items' => array_sum(array_column($rows, 'items')), 'subtotal' => $this->sum($rows, 'subtotal'),
                'discount' => $this->sum($rows, 'discount'), 'tax' => $this->sum($rows, 'tax'), 'total' => $this->sum($rows, 'total'),
            ],
            'tiles'   => [
                $this->tile('Quotations', count($rows), 'int'),
                $this->tile('Total value', $this->sum($rows, 'total'), 'money'),
                $this->tile('Accepted', $this->sum($won, 'total'), 'money', count($won) . ' quotations', 'good'),
                $this->tile('Win rate', $decided ? round(count($won) / $decided * 100, 1) : 0, 'pct', 'of accepted or rejected'),
            ],
            'chart'   => $this->groupChart('Value per status', $rows, 'status', 'total'),
            'options' => [
                $this->opt('status', 'Status', [
                    Quotation::STATUS_DRAFT => 'Draft', Quotation::STATUS_SENT => 'Sent', Quotation::STATUS_ACCEPTED => 'Accepted',
                    Quotation::STATUS_REJECTED => 'Rejected', Quotation::STATUS_EXPIRED => 'Expired',
                    Quotation::STATUS_PENDING_APPROVAL => 'Pending approval', Quotation::STATUS_APPROVED => 'Approved',
                ], 'Any status'),
                $this->opt('validity', 'Validity', ['valid' => 'Still valid', 'expired' => 'Expired'], 'Any validity'),
            ],
        ];
    }

    private function invoicesReport(Business $business, array $f): array
    {
        $list = $this->invoices->listForBusiness($business, $f['q'], $f['status'] ?? null, $this->customerId($f), [
            'date_from' => $f['from'], 'date_to' => $f['to'],
            'date_field' => $f['date_field'] ?? null, 'payment_method' => $f['payment_method'] ?? null,
        ]);
        $list = EloquentCollection::make($list->all())->loadCount('items');
        $rows = $list->map(function (Invoice $i) {
            $overdue = $i->isPaymentDue() && ! in_array($i->status, [Invoice::STATUS_PAID, Invoice::STATUS_CANCELLED], true);

            return [
                '_id'       => $i->id,
                'number'    => $i->invoice_number,
                'customer'  => $i->customer?->name ?? 'Walk-in',
                'phone'     => $i->customer?->phone,
                'reference' => $i->reference,
                'issued'    => $i->issue_date?->toDateString(),
                'due_date'  => $i->due_date?->toDateString(),
                'status'    => $overdue ? 'Overdue' : $i->statusLabel(),
                'payment'   => $i->paymentMethodLabel() ?: null,
                'items'     => (int) $i->items_count,
                'subtotal'  => round((float) $i->subtotal, 2),
                'discount'  => round((float) $i->discount_amount, 2),
                'tax'       => round((float) $i->tax_amount, 2),
                'total'     => round((float) $i->total, 2),
                'notes'     => $i->notes,
            ];
        })->values()->all();

        $paid = array_values(array_filter($rows, fn ($r) => $r['status'] === 'Paid'));
        $late = array_values(array_filter($rows, fn ($r) => $r['status'] === 'Overdue'));
        $open = array_values(array_filter($rows, fn ($r) => ! in_array($r['status'], ['Paid', 'Cancelled'], true)));

        return [
            'note'    => ($f['date_field'] ?? '') === 'due' ? 'Dates filter by due date.' : '',
            'columns' => [
                $this->col('number', 'Invoice #'), $this->col('customer', 'Customer'), $this->more('phone', 'Phone'), $this->more('reference', 'Reference'),
                $this->col('issued', 'Issue date', 'date'), $this->col('due_date', 'Due date', 'date'), $this->col('status', 'Status'),
                $this->col('payment', 'Payment'), $this->col('items', 'Items', 'int'), $this->more('subtotal', 'Subtotal', 'money'),
                $this->more('discount', 'Discount', 'money'), $this->more('tax', 'Tax', 'money'), $this->col('total', 'Amount', 'money'),
                $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $list->values(),
            'totals'  => [
                'items' => array_sum(array_column($rows, 'items')), 'subtotal' => $this->sum($rows, 'subtotal'),
                'discount' => $this->sum($rows, 'discount'), 'tax' => $this->sum($rows, 'tax'), 'total' => $this->sum($rows, 'total'),
            ],
            'tiles'   => [
                $this->tile('Invoices', count($rows), 'int'),
                $this->tile('Total value', $this->sum($rows, 'total'), 'money'),
                $this->tile('Paid', $this->sum($paid, 'total'), 'money', count($paid) . ' invoices', 'good'),
                $this->tile('Unpaid', $this->sum($open, 'total'), 'money', count($open) . ' invoices'),
                $this->tile('Overdue', $this->sum($late, 'total'), 'money', count($late) . ' invoices', $late ? 'bad' : ''),
            ],
            'chart'   => $this->groupChart('Value per status', $rows, 'status', 'total'),
            'options' => [
                $this->opt('date_field', 'Dates by', ['issue' => 'Issue date', 'due' => 'Due date'], null),
                $this->opt('status', 'Status', [
                    Invoice::STATUS_DRAFT => 'Draft', Invoice::STATUS_SENT => 'Sent', Invoice::STATUS_PAID => 'Paid',
                    Invoice::STATUS_OVERDUE => 'Overdue', Invoice::STATUS_CANCELLED => 'Cancelled',
                ], 'Any status'),
                $this->opt('payment_method', 'Payment', Invoice::PAYMENT_METHODS, 'All payments'),
            ],
        ];
    }

    private function ordersReport(Business $business, array $f): array
    {
        $list = $this->orders->listForBusiness($business, $f['q'], $f['status'] ?? null, ['date_from' => $f['from'], 'date_to' => $f['to']]);
        if ($this->customerId($f)) {
            $list = $list->where('customer_id', $this->customerId($f))->values();
        }
        $list = EloquentCollection::make($list->all())->loadCount('items');
        $rows = $list->map(fn (SalesOrder $o) => [
            '_id'       => $o->id,
            'number'    => $o->order_number,
            'customer'  => $o->customer?->name ?? 'Walk-in',
            'phone'     => $o->customer?->phone,
            'reference' => $o->reference,
            'date'      => $o->order_date?->toDateString(),
            'delivery'  => $o->expected_delivery_date?->toDateString(),
            'status'    => $o->statusLabel(),
            'invoice'   => $o->invoice?->invoice_number,
            'items'     => (int) $o->items_count,
            'subtotal'  => round((float) $o->subtotal, 2),
            'discount'  => round((float) $o->discount_amount, 2),
            'tax'       => round((float) $o->tax_amount, 2),
            'total'     => round((float) $o->total, 2),
            'notes'     => $o->notes,
        ])->values()->all();

        $open = array_values(array_filter($rows, fn ($r) => in_array($r['status'], ['Pending', 'Confirmed', 'Processing'], true)));
        $done = array_values(array_filter($rows, fn ($r) => $r['status'] === 'Completed'));

        return [
            'columns' => [
                $this->col('number', 'Order #'), $this->col('customer', 'Customer'), $this->more('phone', 'Phone'), $this->more('reference', 'Reference'),
                $this->col('date', 'Order date', 'date'), $this->col('delivery', 'Expected delivery', 'date'), $this->col('status', 'Status'),
                $this->more('invoice', 'Invoice #'), $this->col('items', 'Items', 'int'), $this->more('subtotal', 'Subtotal', 'money'),
                $this->more('discount', 'Discount', 'money'), $this->more('tax', 'Tax', 'money'), $this->col('total', 'Amount', 'money'),
                $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $list->values(),
            'totals'  => [
                'items' => array_sum(array_column($rows, 'items')), 'subtotal' => $this->sum($rows, 'subtotal'),
                'discount' => $this->sum($rows, 'discount'), 'tax' => $this->sum($rows, 'tax'), 'total' => $this->sum($rows, 'total'),
            ],
            'tiles'   => [
                $this->tile('Orders', count($rows), 'int'),
                $this->tile('Total value', $this->sum($rows, 'total'), 'money'),
                $this->tile('Open', $this->sum($open, 'total'), 'money', count($open) . ' orders'),
                $this->tile('Completed', $this->sum($done, 'total'), 'money', count($done) . ' orders', 'good'),
            ],
            'chart'   => $this->groupChart('Value per status', $rows, 'status', 'total'),
            'options' => [$this->opt('status', 'Status', [
                SalesOrder::STATUS_PENDING => 'Pending', SalesOrder::STATUS_CONFIRMED => 'Confirmed', SalesOrder::STATUS_PROCESSING => 'Processing',
                SalesOrder::STATUS_COMPLETED => 'Completed', SalesOrder::STATUS_CANCELLED => 'Cancelled',
            ], 'Any status')],
        ];
    }

    private function subscriptionsReport(Business $business, array $f): array
    {
        $page = $this->subscriptions->list($business, $f['status'] ?? 'all', $this->customerId($f), $f['q'], self::MAX_ROWS + 1, [
            'date_from' => $f['from'], 'date_to' => $f['to'], 'period' => $f['period'] ?? null,
        ]);
        $labels = CustomerSubscription::statusLabels();
        $perMonth = ['weekly' => 52 / 12, 'monthly' => 1, 'quarterly' => 1 / 3, 'yearly' => 1 / 12];
        $models = EloquentCollection::make($page->items())->load(['sale:id,sale_number', 'invoice:id,invoice_number']);
        $rows = $models->toBase()->map(function (CustomerSubscription $s) use ($labels, $perMonth) {
            $value = (float) $s->price * (float) ($s->quantity ?: 1);

            return [
                '_id'          => $s->id,
                'customer'     => $s->customer?->name ?? '-',
                'phone'        => $s->customer?->phone,
                'product'      => $s->product?->name ?? '-',
                'sku'          => $s->product?->sku,
                'period'       => ucfirst((string) $s->recurring_period),
                'quantity'     => round((float) ($s->quantity ?: 1), 3),
                'unit_price'   => round((float) $s->price, 2),
                'price'        => round($value, 2),
                'monthly'      => round($value * ($perMonth[$s->recurring_period] ?? 1), 2),
                'status'       => $labels[$s->status] ?? ucfirst((string) $s->status),
                'started'      => $s->started_at?->toDateString(),
                'next_bill'    => in_array($s->status, [CustomerSubscription::STATUS_ACTIVE, CustomerSubscription::STATUS_TRIAL], true) ? $s->next_billing_at?->toDateString() : null,
                'last_renewed' => $s->last_renewed_at?->toDateString(),
                'cancelled'    => $s->cancelled_at?->toDateString(),
                'source'       => $s->sale?->sale_number ?? $s->invoice?->invoice_number,
                'notes'        => $s->notes,
                'live'         => $s->status === CustomerSubscription::STATUS_ACTIVE,
            ];
        });
        $live = $rows->where('live', true);
        $rows = $rows->map(fn ($r) => array_diff_key($r, ['live' => 1]))->values()->all();

        return [
            'note'    => 'Monthly value turns each price into a per-month amount.',
            'columns' => [
                $this->col('customer', 'Customer'), $this->more('phone', 'Phone'), $this->col('product', 'Product'), $this->more('sku', 'SKU'),
                $this->col('period', 'Period'), $this->more('quantity', 'Qty', 'qty'), $this->more('unit_price', 'Unit price', 'money'),
                $this->col('price', 'Price', 'money'), $this->col('monthly', 'Monthly value', 'money'), $this->col('status', 'Status'),
                $this->col('started', 'Started', 'date'), $this->col('next_bill', 'Next billing', 'date'), $this->more('last_renewed', 'Last renewed', 'date'),
                $this->more('cancelled', 'Cancelled', 'date'), $this->more('source', 'Bill / invoice #'), $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $models->take(self::MAX_ROWS),
            'totals'  => ['price' => $this->sum($rows, 'price'), 'monthly' => $this->sum($rows, 'monthly')],
            'tiles'   => [
                $this->tile('Subscriptions', count($rows), 'int'),
                $this->tile('Active', $live->count(), 'int', '', 'good'),
                $this->tile('Monthly recurring value', round($live->sum('monthly'), 2), 'money', 'active subscriptions'),
                $this->tile('Yearly recurring value', round($live->sum('monthly') * 12, 2), 'money'),
            ],
            'chart'   => $this->groupChart('Monthly value per billing period', $rows, 'period', 'monthly'),
            'options' => [
                $this->opt('status', 'Status', $labels, 'Any status'),
                $this->opt('period', 'Period', ['weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'yearly' => 'Yearly'], 'All periods'),
            ],
        ];
    }

    private function rentalsReport(Business $business, array $f): array
    {
        $page = $this->rentals->list($business, $f['status'] ?? 'all', $f['q'], self::MAX_ROWS + 1, $this->customerId($f), ['date_from' => $f['from'], 'date_to' => $f['to']]);
        $labels = ProductRental::statusLabels();
        $today = now()->startOfDay();
        $models = EloquentCollection::make($page->items());
        $rows = $models->toBase()->map(function (ProductRental $r) use ($labels, $today) {
            // Same sums as the Rental tab (PosProductRentalApiController::format)
            $days = ($r->rented_at && $r->due_at) ? max(1, (int) $r->rented_at->diffInDays($r->due_at)) : 1;
            $base = round((float) $r->daily_rate * (float) $r->quantity * $days, 2);
            $late = ($r->due_at && $r->returned_at === null && $today->gt($r->due_at)) ? (int) $r->due_at->diffInDays($today) : 0;
            $fee = $r->returned_at !== null ? (float) $r->late_fee : ($late > 0 ? round($late * (float) $r->daily_rate * (float) $r->late_fee_multiplier, 2) : 0.0);
            $status = $r->effectiveStatus();

            return [
                '_id'         => $r->id,
                'customer'    => $r->customer?->name ?? '-',
                'phone'       => $r->customer?->phone,
                'product'     => $r->product?->name ?? '-',
                'sku'         => $r->product?->sku,
                'sale_number' => $r->sale?->sale_number,
                'quantity'    => round((float) $r->quantity, 3),
                'daily_rate'  => round((float) $r->daily_rate, 2),
                'rented'      => $r->rented_at?->toDateString(),
                'due_back'    => $r->due_at?->toDateString(),
                'returned'    => $r->returned_at?->toDateString(),
                'days'        => $days,
                'days_late'   => $late ?: null,
                'status'      => $labels[$status] ?? ucfirst($status),
                'value'       => $base,
                'late_fee'    => round($fee, 2),
                'total'       => round($base + $fee, 2),
            ];
        })->values()->all();

        $byStatus = fn (string $s) => count(array_filter($rows, fn ($r) => $r['status'] === $s));

        return [
            'note'    => 'Late fees on rentals not yet returned are worked out to today.',
            'columns' => [
                $this->col('customer', 'Customer'), $this->more('phone', 'Phone'), $this->col('product', 'Product'), $this->more('sku', 'SKU'),
                $this->col('sale_number', 'Sale #'), $this->more('quantity', 'Qty', 'qty'), $this->more('daily_rate', 'Daily rate', 'money'),
                $this->col('rented', 'Rented', 'date'), $this->col('due_back', 'Due back', 'date'), $this->col('returned', 'Returned', 'date'),
                $this->col('days', 'Days', 'int'), $this->more('days_late', 'Days late', 'int'), $this->col('status', 'Status'),
                $this->col('value', 'Rental value', 'money'), $this->col('late_fee', 'Late fee', 'money'), $this->more('total', 'Total', 'money'),
            ],
            'rows'    => $rows,
            'models'  => $models->take(self::MAX_ROWS),
            'totals'  => [
                'quantity' => round(array_sum(array_column($rows, 'quantity')), 3), 'days' => array_sum(array_column($rows, 'days')),
                'value' => $this->sum($rows, 'value'), 'late_fee' => $this->sum($rows, 'late_fee'), 'total' => $this->sum($rows, 'total'),
            ],
            'tiles'   => [
                $this->tile('Rentals', count($rows), 'int'),
                $this->tile('Out now', $byStatus('Active') + $byStatus('Overdue'), 'int', $byStatus('Overdue') . ' overdue', $byStatus('Overdue') ? 'bad' : ''),
                $this->tile('Rental value', $this->sum($rows, 'value'), 'money'),
                $this->tile('Late fees', $this->sum($rows, 'late_fee'), 'money'),
            ],
            'chart'   => $this->groupChart('Rental value per status', $rows, 'status', 'value'),
            'options' => [$this->opt('status', 'Status', ['active' => 'Active', 'overdue' => 'Overdue', 'returned' => 'Returned', 'cancelled' => 'Cancelled'], 'Any status')],
        ];
    }

    private function revertsReport(Business $business, array $f): array
    {
        $query = SaleRevert::query()->where('business_id', $business->id)->with('user:id,name');
        $this->reverts->applyFilters($query, ['q' => $f['q'], 'reason' => $f['reason'] ?? null, 'date_from' => $f['from'], 'date_to' => $f['to']]);
        $list = $query->orderByDesc('reverted_at')->orderByDesc('id')->limit(self::MAX_ROWS + 1)->get();

        $rows = $list->map(fn (SaleRevert $r) => [
            '_id'         => $r->id,
            'number'      => $r->revert_number,
            'sale_number' => $r->sale_number,
            'sold_at'     => $r->sale_sold_at?->format('Y-m-d H:i'),
            'reverted_at' => $r->reverted_at?->format('Y-m-d H:i'),
            'customer'    => $r->customer_name ?: 'Walk-in',
            'reason'      => SaleRevert::REASONS[$r->reason] ?? ucfirst((string) $r->reason),
            'payment'     => $this->paymentLabel($r->payment_method),
            'items'       => count($r->items ?? []),
            'sale_total'  => round((float) $r->sale_total, 2),
            'sale_cost'   => round((float) $r->sale_cost, 2),
            'paid'        => round((float) $r->amount_paid, 2),
            'returned'    => round((float) $r->returned_total, 2),
            'refunded'    => round((float) $r->amount_refunded, 2),
            'gift_card'   => round((float) $r->gift_card_refunded, 2),
            'reversed'    => round((float) $r->account_reversed, 2),
            'stock_qty'   => round((float) $r->stock_restored_qty, 3),
            'by'          => $r->user?->name,
            'notes'       => $r->notes,
        ])->values()->all();

        return [
            'columns' => [
                $this->col('number', 'Revert #'), $this->col('sale_number', 'Bill #'), $this->more('sold_at', 'Sold', 'datetime'),
                $this->col('reverted_at', 'Reverted', 'datetime'), $this->col('customer', 'Customer'), $this->col('reason', 'Reason'),
                $this->col('payment', 'Payment'), $this->more('items', 'Items', 'int'), $this->col('sale_total', 'Bill total', 'money'),
                $this->more('sale_cost', 'Bill cost', 'money'), $this->more('paid', 'Paid', 'money'), $this->more('returned', 'Returned before', 'money'),
                $this->col('refunded', 'Refunded', 'money'), $this->more('gift_card', 'Gift card back', 'money'),
                $this->col('reversed', 'Account reversed', 'money'), $this->col('stock_qty', 'Stock back', 'qty'), $this->col('by', 'Reverted by'),
                $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $list->take(self::MAX_ROWS)->values(),
            'totals'  => [
                'items' => array_sum(array_column($rows, 'items')), 'sale_cost' => $this->sum($rows, 'sale_cost'), 'paid' => $this->sum($rows, 'paid'),
                'returned' => $this->sum($rows, 'returned'), 'gift_card' => $this->sum($rows, 'gift_card'),
                'sale_total' => $this->sum($rows, 'sale_total'), 'refunded' => $this->sum($rows, 'refunded'),
                'reversed' => $this->sum($rows, 'reversed'), 'stock_qty' => round(array_sum(array_column($rows, 'stock_qty')), 3),
            ],
            'tiles'   => [
                $this->tile('Bills reverted', count($rows), 'int'),
                $this->tile('Value of bills', $this->sum($rows, 'sale_total'), 'money'),
                $this->tile('Cash refunded', $this->sum($rows, 'refunded'), 'money'),
                $this->tile('Stock put back', round(array_sum(array_column($rows, 'stock_qty')), 3), 'qty', 'units'),
            ],
            'chart'   => $this->groupChart('Bills per reason', $rows, 'reason', null),
            'options' => [$this->opt('reason', 'Reason', SaleRevert::REASONS, 'All reasons')],
        ];
    }

    private function chequesReport(Business $business, array $f): array
    {
        $query = SaleCheque::query()->where('business_id', $business->id)->with(['sale:id,sale_number', 'customer:id,name,phone', 'user:id,name', 'claimedBy:id,name', 'depositAccount:id,account_name']);
        $this->cheques->applyFilters($query, ['q' => $f['q'], 'status' => $f['status'] ?? 'all', 'date_from' => $f['from'], 'date_to' => $f['to']]);
        $this->forCustomer($query, $f);
        $list = $query->orderBy('cheque_date')->orderBy('id')->limit(self::MAX_ROWS + 1)->get();

        $rows = $list->map(fn (SaleCheque $c) => [
            '_id'          => $c->id,
            'number'       => $c->cheque_number,
            'bank'         => $c->bank_name,
            'cheque_date'  => $c->cheque_date?->format('Y-m-d'),
            'customer'     => $c->customer?->name ?? 'Walk-in',
            'phone'        => $c->customer?->phone,
            'sale_number'  => $c->sale?->sale_number,
            'status'       => $c->isDue() ? 'Due to claim' : $c->statusLabel(),
            'amount'       => round((float) $c->amount, 2),
            'received'     => $c->created_at?->format('Y-m-d H:i'),
            'received_by'  => $c->user?->name,
            'claimed_at'   => $c->claimed_at?->format('Y-m-d H:i'),
            'claimed_by'   => $c->claimedBy?->name,
            'deposited_to' => $c->depositAccount?->account_name,
            'bounced_at'   => $c->bounced_at?->format('Y-m-d H:i'),
            'bounce'       => $c->bounce_reason,
            'notes'        => $c->notes,
        ])->values()->all();

        $pick = fn (array $labels) => array_values(array_filter($rows, fn ($r) => in_array($r['status'], $labels, true)));
        $pending = $pick(['Pending', 'Due to claim']);
        $due = $pick(['Due to claim']);
        $claimed = $pick(['Claimed']);
        $bounced = $pick(['Bounced']);

        return [
            'columns' => [
                $this->col('number', 'Cheque #'), $this->col('bank', 'Bank'), $this->col('cheque_date', 'Cheque date', 'date'),
                $this->col('customer', 'Customer'), $this->more('phone', 'Phone'), $this->col('sale_number', 'Bill #'), $this->col('status', 'Status'),
                $this->col('amount', 'Amount', 'money'), $this->more('received', 'Received', 'datetime'), $this->more('received_by', 'Received by'),
                $this->more('claimed_at', 'Claimed', 'datetime'), $this->more('claimed_by', 'Claimed by'), $this->more('deposited_to', 'Deposited to'),
                $this->more('bounced_at', 'Bounced', 'datetime'), $this->more('bounce', 'Bounce reason'), $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $list->take(self::MAX_ROWS)->values(),
            'totals'  => ['amount' => $this->sum($rows, 'amount')],
            'tiles'   => [
                $this->tile('Not claimed', $this->sum($pending, 'amount'), 'money', count($pending) . ' cheques'),
                $this->tile('Due to claim', $this->sum($due, 'amount'), 'money', count($due) . ' cheques', $due ? 'bad' : ''),
                $this->tile('Claimed', $this->sum($claimed, 'amount'), 'money', count($claimed) . ' cheques', 'good'),
                $this->tile('Bounced', $this->sum($bounced, 'amount'), 'money', count($bounced) . ' cheques', $bounced ? 'bad' : ''),
            ],
            'chart'   => $this->groupChart('Amount per status', $rows, 'status', 'amount'),
            'options' => [$this->opt('status', 'Status', ['due' => 'Due to claim'] + SaleCheque::STATUSES, 'All cheques')],
        ];
    }

    private function installmentsReport(Business $business, array $f): array
    {
        $query = InstallmentPlan::query()
            ->where('business_id', $business->id)
            ->with(['schedule', 'customer:id,name,phone', 'sale:id,sale_number,sold_at,status', 'user:id,name']);
        if ($f['q']) {
            $like = $this->like($f['q']);
            $query->where(fn ($w) => $w->where('plan_number', 'like', $like)->orWhere('offline_ref', 'like', $like)
                ->orWhere('product_name', 'like', $like)
                ->orWhereHas('sale', fn ($s) => $s->where('sale_number', 'like', $like))
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
        }
        $this->installments->applyStatus($query, (string) ($f['status'] ?? 'all'));
        $this->installments->applyPlanDates($query, ['date_from' => $f['from'], 'date_to' => $f['to']]);
        $this->forCustomer($query, $f);
        $plans = $query->orderByDesc('id')->limit(self::MAX_ROWS + 1)->get();

        $rows = $plans->map(function (InstallmentPlan $p) {
            $v = $this->installments->present($p, full: false);
            $status = $v['status'] === InstallmentPlan::STATUS_ACTIVE ? ($v['is_overdue'] ? 'Overdue' : 'Active') : ucfirst((string) $v['status']);

            return [
                '_id'             => $p->id,
                'number'          => $v['plan_number'],
                'sale_number'     => $v['sale']['sale_number'] ?? null,
                'customer'        => $v['customer']['name'] ?? 'Walk-in',
                'phone'           => $v['customer']['phone'] ?? null,
                'product'         => $v['product']['name'] ?? '-',
                'sku'             => $v['product']['sku'] ?? null,
                'sold'            => $p->sale?->sold_at?->format('Y-m-d'),
                'frequency'       => ucfirst((string) $v['frequency']),
                'installments'    => (int) $v['installments'],
                'paid_count'      => (int) $v['paid_count'],
                'price'           => round((float) $v['price'], 2),
                'down_payment'    => round((float) $v['down_payment'], 2),
                'financed'        => round((float) $v['financed'], 2),
                'interest'        => round((float) $v['interest_total'], 2),
                'payable'         => round((float) $v['total_payable'], 2),
                'per_installment' => round((float) $v['per_installment'], 2),
                'paid'            => round((float) $v['amount_paid'], 2),
                'balance'         => $v['status'] === InstallmentPlan::STATUS_CANCELLED ? 0.0 : round((float) $v['balance'], 2),
                'overdue_count'   => (int) $v['overdue_count'] ?: null,
                'overdue'         => round((float) $v['overdue_amount'], 2),
                'next_due'        => $v['next_due']['due_date'] ?? null,
                'next_amount'     => isset($v['next_due']) ? round((float) $v['next_due']['left'], 2) : null,
                'first_due'       => $v['first_due_date'],
                'last_due'        => $v['last_due_date'],
                'status'          => $status,
                'closed'          => substr((string) ($v['completed_at'] ?? $v['cancelled_at'] ?? ''), 0, 10) ?: null,
                'sold_by'         => $p->user?->name,
                'notes'           => $p->notes,
            ];
        })->values()->all();

        $live = array_values(array_filter($rows, fn ($r) => in_array($r['status'], ['Active', 'Overdue'], true)));
        $late = array_values(array_filter($rows, fn ($r) => $r['status'] === 'Overdue'));

        return [
            'note'    => 'Dates filter by the day the plan was sold.',
            'columns' => [
                $this->col('number', 'Plan #'), $this->more('sale_number', 'Sale #'), $this->col('customer', 'Customer'), $this->more('phone', 'Phone'),
                $this->col('product', 'Product'), $this->more('sku', 'SKU'), $this->col('sold', 'Sold', 'date'), $this->more('frequency', 'Frequency'),
                $this->more('installments', 'Installments', 'int'), $this->col('paid_count', 'Paid inst.', 'int'),
                $this->more('price', 'Cash price', 'money'), $this->more('down_payment', 'Down payment', 'money'), $this->more('financed', 'Financed', 'money'),
                $this->more('interest', 'Interest', 'money'), $this->col('payable', 'Total payable', 'money'), $this->more('per_installment', 'Per installment', 'money'),
                $this->col('paid', 'Paid', 'money'), $this->col('balance', 'Balance', 'money'), $this->more('overdue_count', 'Late inst.', 'int'),
                $this->col('overdue', 'Overdue', 'money'), $this->col('next_due', 'Next due', 'date'), $this->more('next_amount', 'Next amount', 'money'),
                $this->more('first_due', 'First due', 'date'), $this->more('last_due', 'Last due', 'date'), $this->col('status', 'Status'),
                $this->more('closed', 'Completed / cancelled', 'date'), $this->more('sold_by', 'Sold by'), $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $plans->take(self::MAX_ROWS)->values(),
            'totals'  => [
                'installments' => array_sum(array_column($rows, 'installments')), 'paid_count' => array_sum(array_column($rows, 'paid_count')),
                'price' => $this->sum($rows, 'price'), 'down_payment' => $this->sum($rows, 'down_payment'), 'financed' => $this->sum($rows, 'financed'),
                'interest' => $this->sum($rows, 'interest'), 'payable' => $this->sum($rows, 'payable'), 'paid' => $this->sum($rows, 'paid'),
                'balance' => $this->sum($rows, 'balance'), 'overdue' => $this->sum($rows, 'overdue'),
            ],
            'tiles'   => [
                $this->tile('Plans', count($rows), 'int', count($live) . ' running'),
                $this->tile('Outstanding', $this->sum($live, 'balance'), 'money'),
                $this->tile('Overdue', $this->sum($rows, 'overdue'), 'money', count($late) . ' plans', $late ? 'bad' : 'good'),
                $this->tile('Collected', $this->sum($rows, 'paid'), 'money', '', 'good'),
            ],
            'chart'   => $this->groupChart('Balance per customer (top 10)', $live, 'customer', 'balance', 10),
            'options' => [$this->opt('status', 'Status', [
                'active' => 'Active', 'overdue' => 'Overdue', 'due' => 'Due in 7 days', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
            ], 'Any status')],
        ];
    }

    // ── Customers window ────────────────────────────────────────────────

    /** Every customer: what they bought in the period, and what they owe today. */
    private function customersReport(Business $business, array $f): array
    {
        $inRange = function ($q) use ($f) {
            $q->where('status', Sale::STATUS_COMPLETED);
            $this->dateRange($q, 'sold_at', $f);
        };
        $of = fn (string $table) => "{$table}.pos_customer_id";
        $query = Customer::query()
            ->select('pos_customers.*')
            ->where('business_id', $business->id)
            ->with('category:id,name')
            ->withCount(['sales as bills' => $inRange])
            ->withSum(['sales as spent' => $inRange], 'total')
            ->withMax(['sales as last_purchase' => fn ($q) => $q->where('status', Sale::STATUS_COMPLETED)], 'sold_at')
            ->addSelect([
                'credit_due' => Sale::query()->selectRaw('COALESCE(SUM(total - amount_paid), 0)')->whereColumn($of('pos_sales'), 'pos_customers.id')
                    ->where('status', Sale::STATUS_COMPLETED)->where('payment_method', Sale::PAYMENT_CREDIT)->whereRaw('total - amount_paid > 0.005'),
                'installment_due' => InstallmentPlan::query()->selectRaw('COALESCE(SUM(total_payable - amount_paid), 0)')
                    ->whereColumn($of('pos_installment_plans'), 'pos_customers.id')->where('status', InstallmentPlan::STATUS_ACTIVE),
                'open_rentals' => ProductRental::query()->selectRaw('COUNT(*)')->whereColumn($of('pos_product_rentals'), 'pos_customers.id')
                    ->whereNull('returned_at')->whereNotIn('status', [ProductRental::STATUS_RETURNED, ProductRental::STATUS_CANCELLED]),
                'pending_cheques' => SaleCheque::query()->selectRaw('COALESCE(SUM(amount), 0)')->whereColumn($of('pos_sale_cheques'), 'pos_customers.id')
                    ->where('status', SaleCheque::STATUS_PENDING),
                'active_subs' => CustomerSubscription::query()->selectRaw('COUNT(*)')->whereColumn($of('customer_subscriptions'), 'pos_customers.id')
                    ->whereIn('status', [CustomerSubscription::STATUS_ACTIVE, CustomerSubscription::STATUS_TRIAL]),
            ]);
        if ($f['q']) {
            $like = $this->like($f['q']);
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like));
        }
        match ($f['category'] ?? '') {
            ''      => null,
            'none'  => $query->whereNull('customer_category_id'),
            default => $query->where('customer_category_id', (int) $f['category']),
        };
        if (! empty($f['type'])) {
            $f['type'] === 'retail'
                ? $query->where(fn ($w) => $w->where('customer_type', 'retail')->orWhereNull('customer_type'))
                : $query->where('customer_type', $f['type']);
        }
        $customers = $query->orderBy('name')->limit(self::MAX_ROWS + 1)->get();

        $today = now()->startOfDay();
        $joinedInRange = fn (Customer $c) => (! $f['from'] || $c->created_at?->toDateString() >= $f['from'])
            && (! $f['to'] || $c->created_at?->toDateString() <= $f['to']);
        $customers = $customers->filter(fn (Customer $c) => match ($f['show'] ?? '') {
            'buyers'   => (int) $c->bills > 0,
            'inactive' => (int) $c->bills === 0,
            'new'      => $joinedInRange($c),
            'owing'    => (float) $c->credit_due + (float) $c->installment_due > 0.005,
            default    => true,
        });

        $rows = $customers->map(function (Customer $c) use ($today) {
            $bills = (int) $c->bills;
            $spent = round((float) $c->spent, 2);
            $last = $c->last_purchase ? Carbon::parse($c->last_purchase) : null;
            $credit = round((float) $c->credit_due, 2);
            $plans = round(max(0, (float) $c->installment_due), 2);

            return [
                '_id'             => $c->id,
                'name'            => $c->name,
                'phone'           => $c->phone,
                'email'           => $c->email,
                'address'         => $c->address,
                'category'        => $c->category?->name ?? 'No category',
                'type'            => ucfirst((string) ($c->customer_type ?: 'retail')),
                'since'           => $c->created_at?->toDateString(),
                'bills'           => $bills,
                'spent'           => $spent,
                'average'         => $bills ? round($spent / $bills, 2) : null,
                'last_purchase'   => $last?->toDateString(),
                'days_since'      => $last ? (int) $last->copy()->startOfDay()->diffInDays($today) : null,
                'credit_due'      => $credit,
                'installment_due' => $plans,
                'owed'            => round($credit + $plans, 2),
                'open_rentals'    => (int) $c->open_rentals ?: null,
                'pending_cheques' => round((float) $c->pending_cheques, 2) ?: null,
                'subscriptions'   => (int) $c->active_subs ?: null,
                'credit_limit'    => $c->credit_limit !== null ? round((float) $c->credit_limit, 2) : null,
                'notes'           => $c->notes,
            ];
        })->sortBy([['spent', 'desc'], ['name', 'asc']])->values()->all();

        $buyers = array_values(array_filter($rows, fn ($r) => $r['bills'] > 0));
        $owing = array_values(array_filter($rows, fn ($r) => $r['owed'] > 0.005));
        $revenue = $this->sum($rows, 'spent');
        $new = $customers->filter($joinedInRange)->count();
        $categories = CustomerCategory::query()->where('business_id', $business->id)->orderBy('name')->pluck('name', 'id')->all();

        return [
            'note'    => 'Bills and spent count completed bills in the period; what they owe is as of today.',
            'columns' => [
                $this->col('name', 'Customer'), $this->col('phone', 'Phone'), $this->more('email', 'Email'), $this->more('address', 'Address'),
                $this->col('category', 'Category'), $this->more('type', 'Type'), $this->more('since', 'Customer since', 'date'),
                $this->col('bills', 'Bills', 'int'), $this->col('spent', 'Spent', 'money'), $this->more('average', 'Average bill', 'money'),
                $this->col('last_purchase', 'Last purchase', 'date'), $this->more('days_since', 'Days since', 'int'),
                $this->more('credit_due', 'Credit due', 'money'), $this->more('installment_due', 'Installments due', 'money'), $this->col('owed', 'Owes', 'money'),
                $this->more('open_rentals', 'Rentals out', 'int'), $this->more('pending_cheques', 'Cheques to claim', 'money'),
                $this->more('subscriptions', 'Subscriptions', 'int'), $this->more('credit_limit', 'Credit limit', 'money'), $this->more('notes', 'Notes'),
            ],
            'rows'    => $rows,
            'models'  => $customers->values()->take(self::MAX_ROWS),
            'totals'  => [
                'bills' => array_sum(array_column($rows, 'bills')), 'spent' => $revenue,
                'credit_due' => $this->sum($rows, 'credit_due'), 'installment_due' => $this->sum($rows, 'installment_due'),
                'owed' => $this->sum($rows, 'owed'), 'open_rentals' => array_sum(array_column($rows, 'open_rentals')),
                'pending_cheques' => $this->sum($rows, 'pending_cheques'), 'subscriptions' => array_sum(array_column($rows, 'subscriptions')),
            ],
            'tiles'   => [
                $this->tile('Customers', count($rows), 'int', $f['from'] || $f['to'] ? "{$new} joined in this period" : ''),
                $this->tile('Bought something', count($buyers), 'int', count($rows) ? round(count($buyers) / count($rows) * 100) . '% of customers' : ''),
                $this->tile('Spent', $revenue, 'money', count($buyers) ? 'avg ' . number_format($revenue / count($buyers), 2) . ' a buyer' : ''),
                $this->tile('Owed to you', $this->sum($rows, 'owed'), 'money', count($owing) . ' customers', $owing ? 'bad' : 'good'),
            ],
            'chart'   => $this->groupChart('Top buyers (top 10)', $buyers, 'name', 'spent', 10),
            'options' => [
                $this->opt('show', 'Show', ['buyers' => 'Bought in this period', 'inactive' => 'No purchase in this period', 'new' => 'Joined in this period', 'owing' => 'Owe money'], 'All customers'),
                $this->opt('category', 'Category', $categories + ['none' => 'No category'], 'All categories'),
                $this->opt('type', 'Type', ['retail' => 'Retail', 'wholesale' => 'Wholesale'], 'Retail and wholesale'),
            ],
        ];
    }

    /**
     * One customer's statement: bills (charges), what they paid (at the till, credit
     * payments, installment payments) and returns, with the running balance they owe.
     * Bills before the period make up the opening balance.
     */
    private function statementReport(Business $business, array $f, Customer $customer): array
    {
        $sales = Sale::query()->where('business_id', $business->id)->where('pos_customer_id', $customer->id)
            ->where('status', '!=', Sale::STATUS_VOID)
            ->withCount('items')->with(['creditPayments', 'returns'])
            ->orderBy('sold_at')->orderBy('id')->get();
        $plans = InstallmentPlan::query()->where('business_id', $business->id)->whereIn('pos_sale_id', $sales->pluck('id'))
            ->with('payments')->get()->keyBy('pos_sale_id');

        $lines = [];
        $add = function (?Carbon $at, string $type, ?string $ref, string $about, ?float $charge, ?float $payment, int $saleId) use (&$lines) {
            $lines[] = ['at' => $at, 'type' => $type, 'reference' => $ref, 'description' => $about,
                'charge' => $charge !== null ? round($charge, 2) : null, 'payment' => $payment !== null ? round($payment, 2) : null, '_id' => $saleId, 'n' => count($lines)];
        };
        foreach ($sales as $s) {
            $plan = $plans->get($s->id);
            $later = (float) $s->creditPayments->sum('amount');
            $atTill = $plan ? 0.0 : max(0.0, (float) $s->amount_paid - $later);
            $type = $plan ? 'Installment sale' : ($s->payment_method === Sale::PAYMENT_CREDIT ? 'Credit sale' : 'Sale');
            $add($s->sold_at, $type, $s->sale_number, $s->items_count . ' ' . ($s->items_count === 1 ? 'item' : 'items') . ' · ' . $this->paymentLabel($s->payment_method),
                (float) $s->total, $atTill > 0.005 ? $atTill : null, $s->id);
            foreach ($s->creditPayments as $p) {
                $add($p->paid_at ? Carbon::parse($p->paid_at) : null, 'Payment', $p->reference ?: $s->sale_number,
                    'For ' . $s->sale_number . ($p->payment_method ? ' · ' . $this->paymentLabel($p->payment_method) : ''), null, (float) $p->amount, $s->id);
            }
            foreach ($plan?->payments ?? [] as $p) {
                $add($p->paid_at, $p->kind === 'down_payment' ? 'Down payment' : 'Installment payment', $p->receipt_number,
                    'Plan ' . $plan->plan_number . ($p->payment_method ? ' · ' . $this->paymentLabel($p->payment_method) : ''), null, (float) $p->amount, $s->id);
            }
            foreach ($s->returns as $r) {
                $total = (float) $r->total;
                [$charge, $payment, $how] = match ($r->refund_method) {
                    'cash'   => [-$total, -$total, 'cash refund'],
                    'credit' => [-$total, null, 'taken off what they owe'],
                    default  => [null, null, 'no refund'],
                };
                $add($r->returned_at ? Carbon::parse($r->returned_at) : null, 'Return', $r->return_number, 'On ' . $s->sale_number . ' · ' . $how, $charge, $payment, $s->id);
            }
        }
        usort($lines, fn ($a, $b) => [$a['at']?->getTimestamp() ?? 0, $a['n']] <=> [$b['at']?->getTimestamp() ?? 0, $b['n']]);

        $balance = 0.0;
        $opening = 0.0;
        $rows = [];
        foreach ($lines as $l) {
            $balance = round($balance + (float) $l['charge'] - (float) $l['payment'], 2);
            $day = $l['at']?->toDateString();
            if ($f['from'] && $day !== null && $day < $f['from']) {
                $opening = $balance;
                continue;
            }
            if ($f['to'] && $day !== null && $day > $f['to']) {
                continue;
            }
            $rows[] = ['_id' => $l['_id'], 'date' => $l['at']?->format('Y-m-d H:i'), 'type' => $l['type'], 'reference' => $l['reference'],
                'description' => $l['description'], 'charge' => $l['charge'], 'payment' => $l['payment'], 'balance' => $balance];
        }
        $closing = $rows ? end($rows)['balance'] : $opening;
        if ($f['q']) {
            $q = mb_strtolower($f['q']);
            $rows = array_values(array_filter($rows, fn ($r) => str_contains(mb_strtolower($r['type'] . ' ' . $r['reference'] . ' ' . $r['description']), $q)));
        }
        if ($f['from']) {
            array_unshift($rows, ['date' => $f['from'] . ' 00:00', 'type' => 'Opening balance', 'reference' => null,
                'description' => 'Owed before ' . Carbon::parse($f['from'])->format('M j, Y'), 'charge' => null, 'payment' => null, 'balance' => $opening]);
        }

        $bought = array_values(array_filter($rows, fn ($r) => (float) $r['charge'] > 0));

        return [
            'note'    => 'Reverted bills are left out. Invoices and quotations have their own views.',
            'columns' => [
                $this->col('date', 'Date', 'datetime'), $this->col('type', 'Type'), $this->col('reference', 'Reference'),
                $this->col('description', 'Details'), $this->col('charge', 'Charge', 'money'), $this->col('payment', 'Paid', 'money'),
                $this->col('balance', 'Balance', 'money'),
            ],
            'rows'    => $rows,
            'totals'  => ['charge' => $this->sum($rows, 'charge'), 'payment' => $this->sum($rows, 'payment'), 'balance' => $closing],
            'tiles'   => [
                $this->tile('Bills', count($bought), 'int', $customer->phone ?? ''),
                $this->tile('Bought', $this->sum($rows, 'charge'), 'money'),
                $this->tile('Paid', $this->sum($rows, 'payment'), 'money', '', 'good'),
                $this->tile($f['to'] ? 'Balance at the end' : 'Owes now', $closing, 'money', $f['from'] ? 'opening ' . number_format($opening, 2) : '', $closing > 0.005 ? 'bad' : 'good'),
            ],
            'chart'   => $this->timeChart('Bought', $bought, 'date', 'charge'),
            'options' => [],
        ];
    }

    /** One customer's items sold with a warranty. */
    private function warrantyReport(Business $business, array $f): array
    {
        $items = SaleItem::query()
            ->whereNotNull('warranty_expires_at')
            ->whereHas('sale', function ($q) use ($business, $f) {
                $q->where('business_id', $business->id)->where('status', Sale::STATUS_COMPLETED)
                    ->where('pos_customer_id', $this->customerId($f));
                $this->dateRange($q, 'sold_at', $f);
            })
            ->with('sale:id,sale_number,sold_at')
            ->get();
        $today = now()->startOfDay();

        $rows = $items->map(function (SaleItem $i) use ($today) {
            $ends = Carbon::parse($i->warranty_expires_at)->startOfDay();
            $left = (int) $today->diffInDays($ends, false);

            return [
                '_id'         => $i->pos_sale_id,
                'product'     => $i->product_name,
                'sku'         => $i->sku,
                'serial'      => $i->serial_number,
                'sale_number' => $i->sale?->sale_number,
                'sold'        => $i->sale?->sold_at?->toDateString(),
                'warranty'    => $i->warranty_days ? $i->warranty_days . ' days' : ($i->warranty_type ? ucfirst((string) $i->warranty_type) : null),
                'ends'        => $ends->toDateString(),
                'days_left'   => max(0, $left),
                'status'      => $left < 0 ? 'Expired' : ($left <= 30 ? 'Ends soon' : 'Active'),
            ];
        })->sortBy('ends')->values()->all();

        $by = fn (string $s) => count(array_filter($rows, fn ($r) => $r['status'] === $s));

        return [
            'columns' => [
                $this->col('product', 'Item'), $this->col('sku', 'SKU'), $this->col('serial', 'Serial #'), $this->col('sale_number', 'Bill #'),
                $this->col('sold', 'Sold', 'date'), $this->col('warranty', 'Warranty'), $this->col('ends', 'Ends', 'date'),
                $this->col('days_left', 'Days left', 'int'), $this->col('status', 'Status'),
            ],
            'rows'    => $rows,
            'totals'  => [],
            'tiles'   => [
                $this->tile('Items', count($rows), 'int'),
                $this->tile('Under warranty', $by('Active') + $by('Ends soon'), 'int', $by('Ends soon') . ' end in 30 days', 'good'),
                $this->tile('Expired', $by('Expired'), 'int'),
            ],
            'chart'   => null,
            'options' => [],
        ];
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    private function customerId(array $f): ?int
    {
        return ! empty($f['customer_id']) ? (int) $f['customer_id'] : null;
    }

    /** The Customers window's report for one customer limits every tab report to them. */
    private function forCustomer($query, array $f): void
    {
        if ($id = $this->customerId($f)) {
            $query->where($query->getModel()->getTable() . '.pos_customer_id', $id);
        }
    }

    /** Filters for SaleService::applyIndexFilters (Transactions / History). */
    private function saleFilters(array $f): array
    {
        return [
            'q' => (string) $f['q'], 'status' => $f['status'] ?? 'all', 'channel' => $f['channel'] ?? 'all',
            'date_from' => $f['from'], 'date_to' => $f['to'], 'payment_method' => $f['payment_method'] ?? null,
        ];
    }

    private function dateRange($query, string $column, array $f): void
    {
        if ($f['from']) {
            $query->whereDate($column, '>=', $f['from']);
        }
        if ($f['to']) {
            $query->whereDate($column, '<=', $f['to']);
        }
    }

    private function like(string $term): string
    {
        return '%' . addcslashes($term, '%_\\') . '%';
    }

    /**
     * Turns a list report into one of its grouped views: one row per group with a
     * count and the money (and listed) columns added up. Tiles stay as they are:
     * they describe every row the filters matched.
     */
    private function groupView(array $report, array $view): array
    {
        [$label, , , $group, $countLabel, $extra] = $view;
        [$mode, $col] = str_contains($group, ':') ? explode(':', $group, 2) : ['col', $group];
        $source = collect($report['columns'])->firstWhere('key', $col);
        $sums = array_values(array_filter($report['columns'], fn ($c) => $c['type'] === 'money' || in_array($c['key'], $extra, true)));
        $sums = array_map(fn ($c) => array_diff_key($c, ['extra' => 1]), $sums);

        $groups = [];
        foreach ($report['rows'] as $r) {
            $raw = $r[$col] ?? null;
            if ($mode === 'col') {
                $gk = $raw === null || $raw === '' ? '-' : (string) $raw;
                $gl = $gk;
            } elseif (! $raw) {
                $gk = '0000';
                $gl = 'No date';
            } else {
                $d = Carbon::parse($raw);
                [$gk, $gl] = match ($mode) {
                    'day'   => [$d->format('Y-m-d'), $d->format('M j, Y')],
                    'week'  => [$d->copy()->startOfWeek()->format('Y-m-d'), 'Week of ' . $d->copy()->startOfWeek()->format('M j, Y')],
                    default => [$d->format('Y-m'), $d->format('M Y')],
                };
            }
            $g = &$groups[$gk];
            $g['group'] ??= $gl;
            $g['count'] = ($g['count'] ?? 0) + 1;
            foreach ($sums as $c) {
                $g[$c['key']] = round(($g[$c['key']] ?? 0) + (float) ($r[$c['key']] ?? 0), 3);
            }
            unset($g);
        }

        $timed = $mode !== 'col';
        $main = $sums[0]['key'] ?? 'count';
        if ($timed) {
            krsort($groups); // newest first in the table
        } else {
            uasort($groups, fn ($a, $b) => ($b[$main] ?? 0) <=> ($a[$main] ?? 0) ?: $b['count'] <=> $a['count']);
        }
        $rows = array_values($groups);

        $totals = ['count' => count($report['rows'])];
        foreach ($sums as $c) {
            $totals[$c['key']] = $this->sum($rows, $c['key']);
        }

        $mainCol = collect($sums)->firstWhere('key', $main);
        $chartRows = $timed ? array_reverse($rows) : array_slice($rows, 0, 12);
        $chart = $rows ? [
            'title'  => ($mainCol['label'] ?? $countLabel) . ' ' . strtolower($label),
            'type'   => $mainCol ? 'money' : 'int',
            'kind'   => $timed && count($rows) > 1 ? 'time' : 'bars',
            'points' => array_map(fn ($r) => ['label' => $r['group'], 'value' => $r[$main] ?? 0], $chartRows),
        ] : null;

        $groupLabel = $timed ? ['day' => 'Day', 'week' => 'Week', 'month' => 'Month'][$mode] : ($source['label'] ?? 'Group');

        return [
            'columns' => array_merge(
                [$this->col('group', $groupLabel), $this->col('count', $countLabel, 'int')],
                array_map(fn ($c) => $c['type'] === 'money' ? $c : ['type' => $c['type'] === 'qty' ? 'qty' : 'int'] + $c, $sums),
            ),
            'rows'    => $rows,
            'totals'  => $totals,
            'chart'   => $chart,
            'note'    => 'One row per ' . strtolower(str_replace('By ', '', $label)) . '.',
        ] + $report;
    }

    /** $extra: a column the window hides until it is picked under Columns (CSV always has it). */
    private function col(string $key, string $label, string $type = 'text', bool $extra = false): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type] + ($extra ? ['extra' => true] : []);
    }

    private function more(string $key, string $label, string $type = 'text'): array
    {
        return $this->col($key, $label, $type, true);
    }

    private function tile(string $label, $value, string $type, string $sub = '', string $tone = ''): array
    {
        return array_filter(['label' => $label, 'value' => $value, 'type' => $type, 'sub' => $sub, 'tone' => $tone], fn ($v) => $v !== '');
    }

    /** One report filter: a drop-down with an "any" choice first (none when $any is null). */
    private function opt(string $key, string $label, array $choices, ?string $any): array
    {
        $list = [];
        if ($any !== null) {
            $list[] = ['', $any];
        }
        foreach ($choices as $value => $text) {
            $list[] = [(string) $value, $text];
        }

        return ['key' => $key, 'label' => $label, 'choices' => $list];
    }

    private function sum(array $rows, string $key): float
    {
        return round(array_sum(array_map(fn ($r) => (float) ($r[$key] ?? 0), $rows)), 2);
    }

    private function paymentLabel(?string $method): ?string
    {
        return $method ? (self::SALE_PAYMENTS[$method] ?? Invoice::PAYMENT_METHODS[$method] ?? ucwords(str_replace('_', ' ', $method))) : null;
    }

    /** Money over time: by day, or by month when the rows span more than 62 days. */
    private function timeChart(string $title, array $rows, string $dateKey, string $valueKey): ?array
    {
        $byDay = [];
        foreach ($rows as $r) {
            $day = substr((string) ($r[$dateKey] ?? ''), 0, 10);
            if ($day !== '') {
                $byDay[$day] = ($byDay[$day] ?? 0) + (float) ($r[$valueKey] ?? 0);
            }
        }
        if (! $byDay) {
            return null;
        }
        ksort($byDay);
        $days = array_keys($byDay);
        $monthly = Carbon::parse($days[0])->diffInDays(Carbon::parse(end($days))) > 62;
        $points = [];
        foreach ($byDay as $day => $value) {
            $label = $monthly ? Carbon::parse($day)->format('M Y') : Carbon::parse($day)->format('M j');
            $points[$label] = ($points[$label] ?? 0) + $value;
        }

        return [
            'title'  => $title . ($monthly ? ' per month' : ' per day'),
            'type'   => 'money',
            'kind'   => 'time',
            'points' => array_map(fn ($l, $v) => ['label' => $l, 'value' => round($v, 2)], array_keys($points), array_values($points)),
        ];
    }

    /** A value (or a count when $valueKey is null) per group, biggest first. */
    private function groupChart(string $title, array $rows, string $groupKey, ?string $valueKey, int $limit = 12): ?array
    {
        if (! $rows) {
            return null;
        }
        $points = collect($rows)->groupBy(fn ($r) => (string) ($r[$groupKey] ?? '-'))
            ->map(fn (Collection $g, $label) => ['label' => (string) $label, 'value' => $valueKey ? round($g->sum($valueKey), 2) : $g->count()])
            ->sortByDesc('value')->take($limit)->values()->all();

        return ['title' => $title, 'type' => $valueKey ? 'money' : 'int', 'kind' => 'bars', 'points' => $points];
    }

    /** "Dec 1, 2026 - Dec 17, 2026 · Status: Paid · Search: abc" for the PDF / CSV heading. */
    public function filterLine(array $report): string
    {
        $f = $report['filters'];
        $day = fn ($d) => Carbon::parse($d)->format('M j, Y');
        $parts = [match (true) {
            ! empty($f['from']) && ! empty($f['to']) => $day($f['from']) . ' - ' . $day($f['to']),
            ! empty($f['from'])                      => 'From ' . $day($f['from']),
            ! empty($f['to'])                        => 'Up to ' . $day($f['to']),
            default                                  => 'All dates',
        }];
        foreach ($report['options'] as $opt) {
            $value = $f[$opt['key']] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            foreach ($opt['choices'] as [$v, $label]) {
                if ($v === (string) $value && $v !== '') {
                    $parts[] = "{$opt['label']}: {$label}";
                }
            }
        }
        if (! empty($f['q'])) {
            $parts[] = 'Search: ' . $f['q'];
        }
        if ($report['truncated']) {
            $parts[] = 'first ' . number_format(self::MAX_ROWS) . ' rows only';
        }

        return implode(' · ', $parts);
    }

    /** Cell text for the PDF. */
    public function formatCell(string $type, $value): string
    {
        if ($value === null || $value === '') {
            return $type === 'text' ? '' : '-';
        }

        return match ($type) {
            'money'    => number_format((float) $value, 2),
            'int'      => number_format((int) $value),
            'qty'      => rtrim(rtrim(number_format((float) $value, 3), '0'), '.'),
            'pct'      => $value . '%',
            'date'     => Carbon::parse($value)->format('M j, Y'),
            'month'    => Carbon::parse($value . '-01')->format('F Y'),
            'datetime' => Carbon::parse($value)->format('M j, Y g:i A'),
            default    => (string) $value,
        };
    }
}
