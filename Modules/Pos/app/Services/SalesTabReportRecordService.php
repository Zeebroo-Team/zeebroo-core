<?php

namespace Modules\Pos\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Customer;
use Modules\Pos\Models\CustomerSubscription;
use Modules\Pos\Models\InstallmentPayment;
use Modules\Pos\Models\InstallmentPlan;
use Modules\Pos\Models\InstallmentScheduleRow;
use Modules\Pos\Models\ProductRental;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\SaleCheque;
use Modules\Pos\Models\SaleItem;
use Modules\Pos\Models\SaleRevert;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Models\SalesOrder;

/**
 * Sales → Report, "In detail" and a clicked row: each record in full, for the
 * window, the PDF and the CSV. One record is
 *
 *   id, title, subtitle, date, status, tone (good|bad|warn|''), amount {label, value}
 *   fields    [{label, value, type}]   label / value pairs (empty values left out)
 *   sections  [{title, columns, rows, totals}]   the record's lines: items, payments, schedule...
 *   notes     ?string
 *
 * Column and value types are the report's: text, date, datetime, money, int, qty, pct.
 */
class SalesTabReportRecordService
{
    private const TOLERANCE = 0.005;

    private const SALE_PAYMENTS = [
        'cash' => 'Cash', 'card' => 'Card', 'credit' => 'Credit', 'cheque' => 'Cheque', 'installment' => 'Installment',
        'bank_transfer' => 'Bank transfer', 'online' => 'Online',
    ];

    public function __construct(private readonly SaleService $sales) {}

    /** The record behind a report row: a model of the business, or History's Y-m-d day. */
    public function find(Business $business, string $key, string $id): mixed
    {
        if ($key === 'history') {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $id) ? $id : null;
        }
        if (! ctype_digit($id)) {
            return null;
        }
        $class = match ($key) {
            'transactions', 'credits' => Sale::class,
            'quotations'    => Quotation::class,
            'invoices'      => Invoice::class,
            'orders'        => SalesOrder::class,
            'subscriptions' => CustomerSubscription::class,
            'rentals'       => ProductRental::class,
            'reverts'       => SaleRevert::class,
            'cheques'       => SaleCheque::class,
            'installments'  => InstallmentPlan::class,
            'customers'     => Customer::class,
            default         => null,
        };

        return $class ? $class::query()->where('business_id', $business->id)->find((int) $id) : null;
    }

    /**
     * @param  Collection  $models  the report's models in row order (History: Y-m-d days)
     * @param  array  $saleFilters  SaleService::applyIndexFilters filters, for History's bills
     */
    public function records(Business $business, string $key, Collection $models, array $saleFilters = []): array
    {
        if ($models->isEmpty()) {
            return [];
        }
        if ($key === 'history') {
            return $models->map(fn ($day) => $this->dayRecord($business, (string) $day, $saleFilters))->all();
        }

        $list = EloquentCollection::make($models->all());

        return match ($key) {
            'transactions', 'credits' => $this->saleRecords($list),
            'quotations'    => $this->quotationRecords($list),
            'invoices'      => $this->invoiceRecords($list),
            'orders'        => $this->orderRecords($list),
            'subscriptions' => $this->subscriptionRecords($list),
            'rentals'       => $this->rentalRecords($list),
            'reverts'       => $this->revertRecords($list),
            'cheques'       => $this->chequeRecords($list),
            'installments'  => $this->planRecords($list),
            'customers'     => $this->customerRecords($list, $saleFilters),
            default         => [],
        };
    }

    // ── Sales (Transactions, Pending Credits) ─────────────────────────────

    private function saleRecords(EloquentCollection $sales): array
    {
        $sales->load([
            'customer:id,name,phone,email,address', 'user:id,name', 'branch:id,name', 'items',
            'creditPayments', 'cheque', 'returns', 'installmentPlan:id,pos_sale_id,plan_number',
        ]);

        return $sales->map(function (Sale $s) {
            $void = $s->status === Sale::STATUS_VOID;
            $credit = $s->payment_method === Sale::PAYMENT_CREDIT;
            $overdue = $credit && ! $void && $s->isCreditOverdue();
            $cost = round($s->items->sum(fn (SaleItem $i) => (float) $i->unit_cost * (float) $i->quantity), 2);
            $status = $void ? 'Reverted' : ($overdue ? 'Overdue' : ($credit && $s->creditDue() > self::TOLERANCE ? 'Credit due' : 'Completed'));

            $items = $s->items->sortBy('sort_order')->map(fn (SaleItem $i) => [
                'product'  => trim($i->product_name . ($i->selling_unit_label ? " ({$i->selling_unit_label})" : '')),
                'sku'      => $i->sku,
                'serial'   => $i->serial_number,
                'qty'      => round((float) $i->quantity, 3),
                'price'    => round((float) $i->unit_sell_price, 2),
                'discount' => round((float) $i->discount_amount, 2) ?: null,
                'total'    => round((float) $i->line_total, 2),
                'cost'     => $i->unit_cost !== null ? round((float) $i->unit_cost * (float) $i->quantity, 2) : null,
                'profit'   => $i->unit_cost !== null ? round((float) $i->line_total - (float) $i->unit_cost * (float) $i->quantity, 2) : null,
                'warranty' => $i->warranty_expires_at ? Carbon::parse($i->warranty_expires_at)->toDateString() : null,
            ])->values()->all();

            $sections = [$this->section('Items', [
                $this->col('product', 'Item'), $this->col('sku', 'SKU'), $this->col('serial', 'Serial #'), $this->col('qty', 'Qty', 'qty'),
                $this->col('price', 'Unit price', 'money'), $this->col('discount', 'Discount', 'money'), $this->col('total', 'Line total', 'money'),
                $this->col('cost', 'Cost', 'money'), $this->col('profit', 'Profit', 'money'), $this->col('warranty', 'Warranty until', 'date'),
            ], $items, ['qty', 'discount', 'total', 'cost', 'profit'])];

            if ($s->creditPayments->isNotEmpty()) {
                $sections[] = $this->section('Payments received', [
                    $this->col('date', 'Date', 'datetime'), $this->col('reference', 'Reference'), $this->col('method', 'Method'), $this->col('amount', 'Amount', 'money'),
                ], $s->creditPayments->map(fn ($p) => [
                    'date'      => $p->paid_at ? Carbon::parse($p->paid_at)->format('Y-m-d H:i') : null,
                    'reference' => $p->reference,
                    'method'    => $this->payment($p->payment_method),
                    'amount'    => round((float) $p->amount, 2),
                ])->values()->all(), ['amount']);
            }
            if ($s->cheque) {
                $c = $s->cheque;
                $sections[] = $this->section('Cheque', [
                    $this->col('number', 'Cheque #'), $this->col('bank', 'Bank'), $this->col('date', 'Cheque date', 'date'),
                    $this->col('status', 'Status'), $this->col('amount', 'Amount', 'money'),
                ], [[
                    'number' => $c->cheque_number, 'bank' => $c->bank_name, 'date' => $c->cheque_date?->toDateString(),
                    'status' => $c->isDue() ? 'Due to claim' : $c->statusLabel(), 'amount' => round((float) $c->amount, 2),
                ]]);
            }
            if ($s->returns->isNotEmpty()) {
                $sections[] = $this->section('Returns', [
                    $this->col('number', 'Return #'), $this->col('date', 'Date', 'datetime'), $this->col('method', 'Refund'),
                    $this->col('reason', 'Reason'), $this->col('total', 'Amount', 'money'),
                ], $s->returns->map(fn ($r) => [
                    'number' => $r->return_number,
                    'date'   => $r->returned_at ? Carbon::parse($r->returned_at)->format('Y-m-d H:i') : null,
                    'method' => $this->payment($r->refund_method),
                    'reason' => $r->refund_reason,
                    'total'  => round((float) $r->total, 2),
                ])->values()->all(), ['total']);
            }

            return $this->record($s->id, $s->sale_number, $s->customer?->name ?? 'Walk-in', $s->sold_at?->format('Y-m-d H:i'), $status,
                ['Total', round((float) $s->total, 2)], [
                    $this->field('Date', $s->sold_at?->format('Y-m-d H:i'), 'datetime'),
                    $this->field('Customer', $s->customer?->name ?? 'Walk-in'),
                    $this->field('Phone', $s->customer?->phone),
                    $this->field('Email', $s->customer?->email),
                    $this->field('Address', $s->customer?->address),
                    $this->field('Channel', $s->channel === Sale::CHANNEL_ONLINE ? 'Online' : 'POS'),
                    $this->field('Payment', $this->payment($s->payment_method)),
                    $this->field('Branch', $s->branch?->name),
                    $this->field('Sold by', $s->user?->name),
                    $this->field('Subtotal', $s->subtotal, 'money'),
                    $this->field('Discount' . ((float) $s->discount_percent > 0 ? ' (' . (float) $s->discount_percent . '%)' : ''), (float) $s->discount_amount ?: null, 'money'),
                    $this->field('Coupon discount', (float) $s->coupon_discount ?: null, 'money'),
                    $this->field('Gift card', (float) $s->gift_card_amount ?: null, 'money'),
                    $this->field('Job advance used', (float) $s->job_advance_amount ?: null, 'money'),
                    $this->field('Total', $s->total, 'money'),
                    $this->field('Paid', $s->amount_paid, 'money'),
                    $this->field('Cash given', $s->amount_tendered, 'money'),
                    $this->field('Change', (float) $s->change_amount ?: null, 'money'),
                    $this->field('Credit due', $credit && ! $void ? $s->creditDue() : null, 'money'),
                    $this->field('Credit due date', $s->credit_due_date?->toDateString(), 'date'),
                    $this->field('Cost', $void ? null : $cost, 'money'),
                    $this->field('Profit', $void ? null : round((float) $s->total - $cost, 2), 'money'),
                    $this->field('Installment plan', $s->installmentPlan?->plan_number),
                    $this->field('Offline ref', $s->offline_ref),
                ], $sections, $s->notes);
        })->all();
    }

    // ── History: one day with its bills ──────────────────────────────────

    private function dayRecord(Business $business, string $day, array $saleFilters): array
    {
        $query = $business->sales()->with(['customer:id,name', 'items:id,pos_sale_id,product_name,sku,quantity,line_total,unit_cost']);
        $this->sales->applyIndexFilters($query, ['date_from' => $day, 'date_to' => $day] + $saleFilters);
        $sales = $query->orderBy('sold_at')->orderBy('id')->get();

        $bills = $sales->map(function (Sale $s) {
            $void = $s->status === Sale::STATUS_VOID;
            $cost = round($s->items->sum(fn ($i) => (float) $i->unit_cost * (float) $i->quantity), 2);

            return [
                'number'   => $s->sale_number,
                'time'     => $s->sold_at?->format('g:i A'),
                'customer' => $s->customer?->name ?? 'Walk-in',
                'payment'  => $this->payment($s->payment_method),
                'status'   => $void ? 'Reverted' : 'Completed',
                'items'    => $s->items->count(),
                'total'    => round((float) $s->total, 2),
                'profit'   => $void ? null : round((float) $s->total - $cost, 2),
            ];
        })->values()->all();

        $products = [];
        foreach ($sales->where('status', '!=', Sale::STATUS_VOID) as $s) {
            foreach ($s->items as $i) {
                $k = $i->product_name . '|' . $i->sku;
                $p = &$products[$k];
                $p['product'] ??= $i->product_name;
                $p['sku'] ??= $i->sku;
                $p['qty'] = round(($p['qty'] ?? 0) + (float) $i->quantity, 3);
                $p['revenue'] = round(($p['revenue'] ?? 0) + (float) $i->line_total, 2);
                $p['cost'] = round(($p['cost'] ?? 0) + (float) $i->unit_cost * (float) $i->quantity, 2);
                $p['profit'] = round($p['revenue'] - $p['cost'], 2);
                unset($p);
            }
        }
        uasort($products, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        $done = array_values(array_filter($bills, fn ($b) => $b['status'] === 'Completed'));
        $revenue = round(array_sum(array_column($done, 'total')), 2);
        $profit = round(array_sum(array_column($done, 'profit')), 2);

        return $this->record($day, Carbon::parse($day)->format('l, M j, Y'), count($bills) . ' ' . (count($bills) === 1 ? 'bill' : 'bills'), $day, '',
            ['Revenue', $revenue], [
                $this->field('Bills', count($bills), 'int'),
                $this->field('Completed', count($done), 'int'),
                $this->field('Reverted', count($bills) - count($done) ?: null, 'int'),
                $this->field('Revenue', $revenue, 'money'),
                $this->field('Cost', round($revenue - $profit, 2), 'money'),
                $this->field('Profit', $profit, 'money'),
                $this->field('Average sale', $done ? round($revenue / count($done), 2) : null, 'money'),
                $this->field('Items sold', round(array_sum(array_column($products, 'qty')), 3), 'qty'),
            ], [
                $this->section('Bills', [
                    $this->col('number', 'Sale #'), $this->col('time', 'Time'), $this->col('customer', 'Customer'), $this->col('payment', 'Payment'),
                    $this->col('status', 'Status'), $this->col('items', 'Items', 'int'), $this->col('total', 'Total', 'money'), $this->col('profit', 'Profit', 'money'),
                ], $bills, ['items', 'total', 'profit']),
                $this->section('Products sold', [
                    $this->col('product', 'Product'), $this->col('sku', 'SKU'), $this->col('qty', 'Qty', 'qty'),
                    $this->col('revenue', 'Revenue', 'money'), $this->col('cost', 'Cost', 'money'), $this->col('profit', 'Profit', 'money'),
                ], array_values($products), ['qty', 'revenue', 'cost', 'profit']),
            ]);
    }

    // ── Quotations, invoices, sales orders ───────────────────────────────

    private function quotationRecords(EloquentCollection $list): array
    {
        $list->load(['customer:id,name,phone,email,address', 'items']);

        return $list->map(fn (Quotation $q) => $this->record($q->id, $q->quote_number, $q->customer?->name ?? 'Walk-in',
            $q->quote_date?->toDateString(), $q->statusLabel(), ['Amount', round((float) $q->total, 2)], [
                $this->field('Date', $q->quote_date?->toDateString(), 'date'),
                $this->field('Valid until', $q->expiry_date?->toDateString(), 'date'),
                $this->field('Customer', $q->customer?->name ?? 'Walk-in'),
                $this->field('Phone', $q->customer?->phone),
                $this->field('Email', $q->customer?->email),
                $this->field('Address', $q->customer_address ?: $q->customer?->address),
                $this->field('Reference', $q->reference),
                $this->field('Version', (int) $q->version > 1 ? $q->version : null, 'int'),
                $this->field('Prepared by', trim($q->prepared_by_name . ($q->prepared_by_designation ? ", {$q->prepared_by_designation}" : '')) ?: null),
                $this->field('Sent', $q->sent_at?->format('Y-m-d H:i'), 'datetime'),
                $this->field('Sent by', $q->sent_via ? ucfirst((string) $q->sent_via) : null),
                $this->field('Approved', $q->approved_at?->format('Y-m-d H:i'), 'datetime'),
                $this->field('Subtotal', $q->subtotal, 'money'),
                $this->field('Discount', (float) $q->discount_amount ?: null, 'money'),
                $this->field('Tax', (float) $q->tax_amount ?: null, 'money'),
                $this->field('Total', $q->total, 'money'),
            ], [$this->section('Items', [
                $this->col('description', 'Item'), $this->col('qty', 'Qty', 'qty'), $this->col('price', 'Unit price', 'money'),
                $this->col('discount', 'Discount', 'money'), $this->col('tax', 'Tax', 'money'), $this->col('total', 'Line total', 'money'),
            ], $q->items->sortBy('sort_order')->map(fn ($i) => [
                'description' => trim($i->description . ($i->notes ? " - {$i->notes}" : '')),
                'qty'         => round((float) $i->quantity, 3),
                'price'       => round((float) $i->unit_price, 2),
                'discount'    => round((float) $i->discount_amount, 2) ?: null,
                'tax'         => round((float) $i->tax_amount, 2) ?: null,
                'total'       => round((float) $i->line_total, 2),
            ])->values()->all(), ['qty', 'discount', 'tax', 'total'])], $q->notes))->all();
    }

    private function invoiceRecords(EloquentCollection $list): array
    {
        $list->load(['customer:id,name,phone,email,address', 'items']);

        return $list->map(function (Invoice $i) {
            $overdue = $i->isPaymentDue() && ! in_array($i->status, [Invoice::STATUS_PAID, Invoice::STATUS_CANCELLED], true);

            return $this->record($i->id, $i->invoice_number, $i->customer?->name ?? 'Walk-in', $i->issue_date?->toDateString(),
                $overdue ? 'Overdue' : $i->statusLabel(), ['Amount', round((float) $i->total, 2)], [
                    $this->field('Issue date', $i->issue_date?->toDateString(), 'date'),
                    $this->field('Due date', $i->due_date?->toDateString(), 'date'),
                    $this->field('Customer', $i->customer?->name ?? 'Walk-in'),
                    $this->field('Phone', $i->customer?->phone),
                    $this->field('Email', $i->customer?->email),
                    $this->field('Address', $i->customer?->address),
                    $this->field('Reference', $i->reference),
                    $this->field('Payment', $i->paymentMethodLabel() ?: null),
                    $this->field('Subtotal', $i->subtotal, 'money'),
                    $this->field('Discount', (float) $i->discount_amount ?: null, 'money'),
                    $this->field('Tax', (float) $i->tax_amount ?: null, 'money'),
                    $this->field('Total', $i->total, 'money'),
                ], [$this->section('Items', [
                    $this->col('description', 'Item'), $this->col('serial', 'Serial #'), $this->col('qty', 'Qty', 'qty'),
                    $this->col('price', 'Unit price', 'money'), $this->col('discount', 'Discount'), $this->col('tax', 'Tax'),
                    $this->col('total', 'Line total', 'money'),
                ], $i->items->sortBy('sort_order')->map(fn ($l) => [
                    'description' => $l->description . ($l->is_subscription ? ' (recurring ' . $l->subscription_period . ')' : '')
                        . ($l->rental_return_date ? ' (rental, back ' . Carbon::parse($l->rental_return_date)->format('M j, Y') . ')' : ''),
                    'serial'      => $l->serial_number,
                    'qty'         => round((float) $l->quantity, 3),
                    'price'       => round((float) $l->unit_price, 2),
                    'discount'    => $this->lineDiscount($l->discount_type, $l->discount_value),
                    'tax'         => (float) $l->tax_pct > 0 ? (float) $l->tax_pct . '%' . ($l->tax_type ? ' ' . $l->tax_type : '') : null,
                    'total'       => round((float) $l->line_total, 2),
                ])->values()->all(), ['qty', 'total'])], $i->notes);
        })->all();
    }

    private function orderRecords(EloquentCollection $list): array
    {
        $list->load(['customer:id,name,phone,email,address', 'items', 'invoice:id,invoice_number']);

        return $list->map(fn (SalesOrder $o) => $this->record($o->id, $o->order_number, $o->customer?->name ?? 'Walk-in',
            $o->order_date?->toDateString(), $o->statusLabel(), ['Amount', round((float) $o->total, 2)], [
                $this->field('Order date', $o->order_date?->toDateString(), 'date'),
                $this->field('Expected delivery', $o->expected_delivery_date?->toDateString(), 'date'),
                $this->field('Customer', $o->customer?->name ?? 'Walk-in'),
                $this->field('Phone', $o->customer?->phone),
                $this->field('Email', $o->customer?->email),
                $this->field('Address', $o->customer?->address),
                $this->field('Reference', $o->reference),
                $this->field('Invoice', $o->invoice?->invoice_number),
                $this->field('Subtotal', $o->subtotal, 'money'),
                $this->field('Discount', (float) $o->discount_amount ?: null, 'money'),
                $this->field('Tax', (float) $o->tax_amount ?: null, 'money'),
                $this->field('Total', $o->total, 'money'),
            ], [$this->section('Items', [
                $this->col('description', 'Item'), $this->col('qty', 'Qty', 'qty'), $this->col('price', 'Unit price', 'money'),
                $this->col('discount', 'Discount'), $this->col('tax', 'Tax'), $this->col('total', 'Line total', 'money'),
            ], $o->items->sortBy('sort_order')->map(fn ($l) => [
                'description' => $l->description,
                'qty'         => round((float) $l->quantity, 3),
                'price'       => round((float) $l->unit_price, 2),
                'discount'    => $this->lineDiscount($l->discount_type, $l->discount_value),
                'tax'         => (float) $l->tax_pct > 0 ? (float) $l->tax_pct . '%' . ($l->tax_type ? ' ' . $l->tax_type : '') : null,
                'total'       => round((float) $l->line_total, 2),
            ])->values()->all(), ['qty', 'total'])], $o->notes))->all();
    }

    // ── Recurring sales, rentals ─────────────────────────────────────────

    private function subscriptionRecords(EloquentCollection $list): array
    {
        $list->load(['customer:id,name,phone,email,address', 'product:id,name,sku', 'sale:id,sale_number', 'invoice:id,invoice_number']);
        $labels = CustomerSubscription::statusLabels();
        $perMonth = ['weekly' => 52 / 12, 'monthly' => 1, 'quarterly' => 1 / 3, 'yearly' => 1 / 12];

        return $list->map(function (CustomerSubscription $s) use ($labels, $perMonth) {
            $value = round((float) $s->price * (float) ($s->quantity ?: 1), 2);
            $live = in_array($s->status, [CustomerSubscription::STATUS_ACTIVE, CustomerSubscription::STATUS_TRIAL], true);

            return $this->record($s->id, $s->product?->name ?? 'Subscription', $s->customer?->name ?? '-', $s->started_at?->toDateString(),
                $labels[$s->status] ?? ucfirst((string) $s->status), ['Per ' . $this->periodWord($s->recurring_period), $value], [
                    $this->field('Customer', $s->customer?->name),
                    $this->field('Phone', $s->customer?->phone),
                    $this->field('Email', $s->customer?->email),
                    $this->field('Product', $s->product?->name),
                    $this->field('SKU', $s->product?->sku),
                    $this->field('Billing period', ucfirst((string) $s->recurring_period)),
                    $this->field('Quantity', (float) ($s->quantity ?: 1), 'qty'),
                    $this->field('Unit price', $s->price, 'money'),
                    $this->field('Price per period', $value, 'money'),
                    $this->field('Monthly value', round($value * ($perMonth[$s->recurring_period] ?? 1), 2), 'money'),
                    $this->field('Free trial', $s->free_trial ? 'Yes' : null),
                    $this->field('Started', $s->started_at?->toDateString(), 'date'),
                    $this->field('Next billing', $live ? $s->next_billing_at?->toDateString() : null, 'date'),
                    $this->field('Last renewed', $s->last_renewed_at?->toDateString(), 'date'),
                    $this->field('Last reminder', $s->last_notified_at?->toDateString(), 'date'),
                    $this->field('Cancelled', $s->cancelled_at?->toDateString(), 'date'),
                    $this->field('Sold on bill', $s->sale?->sale_number),
                    $this->field('Sold on invoice', $s->invoice?->invoice_number),
                ], [], $s->notes);
        })->all();
    }

    private function rentalRecords(EloquentCollection $list): array
    {
        $list->load(['customer:id,name,phone,email,address', 'product:id,name,sku', 'sale:id,sale_number']);
        $labels = ProductRental::statusLabels();
        $today = now()->startOfDay();

        return $list->map(function (ProductRental $r) use ($labels, $today) {
            $days = ($r->rented_at && $r->due_at) ? max(1, (int) $r->rented_at->diffInDays($r->due_at)) : 1;
            $base = round((float) $r->daily_rate * (float) $r->quantity * $days, 2);
            $late = ($r->due_at && $r->returned_at === null && $today->gt($r->due_at)) ? (int) $r->due_at->diffInDays($today) : 0;
            $fee = $r->returned_at !== null ? (float) $r->late_fee : ($late > 0 ? round($late * (float) $r->daily_rate * (float) $r->late_fee_multiplier, 2) : 0.0);
            $status = $r->effectiveStatus();

            return $this->record($r->id, $r->product?->name ?? 'Rental', $r->customer?->name ?? '-', $r->rented_at?->toDateString(),
                $labels[$status] ?? ucfirst($status), ['Total', round($base + $fee, 2)], [
                    $this->field('Customer', $r->customer?->name),
                    $this->field('Phone', $r->customer?->phone),
                    $this->field('Address', $r->customer?->address),
                    $this->field('Product', $r->product?->name),
                    $this->field('SKU', $r->product?->sku),
                    $this->field('Bill', $r->sale?->sale_number),
                    $this->field('Quantity', (float) $r->quantity, 'qty'),
                    $this->field('Daily rate', $r->daily_rate, 'money'),
                    $this->field('Rented', $r->rented_at?->toDateString(), 'date'),
                    $this->field('Due back', $r->due_at?->toDateString(), 'date'),
                    $this->field('Returned', $r->returned_at?->toDateString(), 'date'),
                    $this->field('Days', $days, 'int'),
                    $this->field('Days late', $late ?: null, 'int'),
                    $this->field('Rental value', $base, 'money'),
                    $this->field('Late fee rate', (float) $r->late_fee_multiplier ? (float) $r->late_fee_multiplier . 'x daily rate' : null),
                    $this->field($r->returned_at ? 'Late fee' : 'Late fee so far', $fee ?: null, 'money'),
                    $this->field('Total', round($base + $fee, 2), 'money'),
                ], []);
        })->all();
    }

    // ── Reverted bills, cheques ──────────────────────────────────────────

    private function revertRecords(EloquentCollection $list): array
    {
        $list->load(['user:id,name']);

        return $list->map(function (SaleRevert $r) {
            $items = array_map(fn ($i) => [
                'product'   => $i['product_name'] ?? '-',
                'sku'       => $i['sku'] ?? null,
                'qty'       => round((float) ($i['quantity'] ?? 0), 3),
                'returned'  => round((float) ($i['returned_quantity'] ?? 0), 3) ?: null,
                'restocked' => round((float) ($i['restocked_quantity'] ?? 0), 3),
                'price'     => round((float) ($i['unit_sell_price'] ?? 0), 2),
                'total'     => round((float) ($i['line_total'] ?? 0), 2),
            ], $r->items ?? []);

            return $this->record($r->id, $r->revert_number, ($r->customer_name ?: 'Walk-in') . ' · bill ' . $r->sale_number,
                $r->reverted_at?->format('Y-m-d H:i'), SaleRevert::REASONS[$r->reason] ?? ucfirst((string) $r->reason),
                ['Bill total', round((float) $r->sale_total, 2)], [
                    $this->field('Bill', $r->sale_number),
                    $this->field('Sold', $r->sale_sold_at?->format('Y-m-d H:i'), 'datetime'),
                    $this->field('Reverted', $r->reverted_at?->format('Y-m-d H:i'), 'datetime'),
                    $this->field('Reverted by', $r->user?->name),
                    $this->field('Customer', $r->customer_name ?: 'Walk-in'),
                    $this->field('Reason', SaleRevert::REASONS[$r->reason] ?? ucfirst((string) $r->reason)),
                    $this->field('Payment', $this->payment($r->payment_method)),
                    $this->field('Bill total', $r->sale_total, 'money'),
                    $this->field('Bill cost', $r->sale_cost, 'money'),
                    $this->field('Paid', $r->amount_paid, 'money'),
                    $this->field('Returned before', (float) $r->returned_total ?: null, 'money'),
                    $this->field('Cash refunded', $r->amount_refunded, 'money'),
                    $this->field('Gift card back', (float) $r->gift_card_refunded ?: null, 'money'),
                    $this->field('Account reversed', (float) $r->account_reversed ?: null, 'money'),
                    $this->field('Stock put back', (float) $r->stock_restored_qty, 'qty'),
                ], [$this->section('Items on the bill', [
                    $this->col('product', 'Item'), $this->col('sku', 'SKU'), $this->col('qty', 'Sold', 'qty'), $this->col('returned', 'Returned before', 'qty'),
                    $this->col('restocked', 'Back in stock', 'qty'), $this->col('price', 'Unit price', 'money'), $this->col('total', 'Line total', 'money'),
                ], $items, ['qty', 'returned', 'restocked', 'total'])], $r->notes);
        })->all();
    }

    private function chequeRecords(EloquentCollection $list): array
    {
        $list->load(['sale:id,sale_number,total,sold_at', 'customer:id,name,phone,email,address', 'user:id,name', 'claimedBy:id,name', 'depositAccount:id,account_name']);

        return $list->map(fn (SaleCheque $c) => $this->record($c->id, 'Cheque ' . $c->cheque_number, ($c->bank_name ?: '-') . ' · ' . ($c->customer?->name ?? 'Walk-in'),
            $c->cheque_date?->toDateString(), $c->isDue() ? 'Due to claim' : $c->statusLabel(), ['Amount', round((float) $c->amount, 2)], [
                $this->field('Cheque #', $c->cheque_number),
                $this->field('Bank', $c->bank_name),
                $this->field('Cheque date', $c->cheque_date?->toDateString(), 'date'),
                $this->field('Amount', $c->amount, 'money'),
                $this->field('Customer', $c->customer?->name ?? 'Walk-in'),
                $this->field('Phone', $c->customer?->phone),
                $this->field('Bill', $c->sale?->sale_number),
                $this->field('Bill total', $c->sale?->total, 'money'),
                $this->field('Bill date', $c->sale?->sold_at?->format('Y-m-d H:i'), 'datetime'),
                $this->field('Received', $c->created_at?->format('Y-m-d H:i'), 'datetime'),
                $this->field('Received by', $c->user?->name),
                $this->field('Claimed', $c->claimed_at?->format('Y-m-d H:i'), 'datetime'),
                $this->field('Claimed by', $c->claimedBy?->name),
                $this->field('Deposited to', $c->depositAccount?->account_name),
                $this->field('Bounced', $c->bounced_at?->format('Y-m-d H:i'), 'datetime'),
                $this->field('Bounce reason', $c->bounce_reason),
            ], [], $c->notes))->all();
    }

    // ── Customers ────────────────────────────────────────────────────────

    /**
     * Each customer in full: contact, totals, and their bills in the period, unpaid
     * credit, installment plans, rentals out, cheques and subscriptions. Loaded for
     * all the customers at once (one query per kind), not one by one.
     */
    private function customerRecords(EloquentCollection $customers, array $saleFilters): array
    {
        $customers->loadMissing('category:id,name');
        $ids = $customers->pluck('id');
        $bizId = $customers->first()->business_id;
        $from = $saleFilters['date_from'] ?? null;
        $to = $saleFilters['date_to'] ?? null;

        $sales = Sale::query()->where('business_id', $bizId)->whereIn('pos_customer_id', $ids)
            ->when($from, fn ($q) => $q->whereDate('sold_at', '>=', $from))->when($to, fn ($q) => $q->whereDate('sold_at', '<=', $to))
            ->withCount('items')->orderByDesc('sold_at')->get()->groupBy('pos_customer_id');
        $credit = Sale::query()->where('business_id', $bizId)->whereIn('pos_customer_id', $ids)
            ->where('status', Sale::STATUS_COMPLETED)->where('payment_method', Sale::PAYMENT_CREDIT)->whereRaw('total - amount_paid > 0.005')
            ->orderBy('sold_at')->get()->groupBy('pos_customer_id');
        $plans = InstallmentPlan::query()->where('business_id', $bizId)->whereIn('pos_customer_id', $ids)
            ->with('schedule')->orderByDesc('id')->get()->groupBy('pos_customer_id');
        $rentals = ProductRental::query()->where('business_id', $bizId)->whereIn('pos_customer_id', $ids)
            ->whereNull('returned_at')->whereNotIn('status', [ProductRental::STATUS_RETURNED, ProductRental::STATUS_CANCELLED])
            ->with('product:id,name')->orderBy('due_at')->get()->groupBy('pos_customer_id');
        $cheques = SaleCheque::query()->where('business_id', $bizId)->whereIn('pos_customer_id', $ids)
            ->with('sale:id,sale_number')->orderByDesc('cheque_date')->get()->groupBy('pos_customer_id');
        $subs = CustomerSubscription::query()->where('business_id', $bizId)->whereIn('pos_customer_id', $ids)
            ->with('product:id,name')->orderByDesc('id')->get()->groupBy('pos_customer_id');
        $labels = CustomerSubscription::statusLabels();
        $today = now()->startOfDay();

        return $customers->map(function (Customer $c) use ($sales, $credit, $plans, $rentals, $cheques, $subs, $labels, $today) {
            $bills = $sales->get($c->id, collect());
            $done = $bills->where('status', Sale::STATUS_COMPLETED);
            $spent = round((float) $done->sum('total'), 2);
            $due = $credit->get($c->id, collect());
            $creditDue = round($due->sum(fn (Sale $s) => $s->creditDue()), 2);
            $myPlans = $plans->get($c->id, collect());
            $planDue = round($myPlans->where('status', InstallmentPlan::STATUS_ACTIVE)->sum(fn ($p) => max(0, (float) $p->total_payable - (float) $p->amount_paid)), 2);
            $last = $done->first()?->sold_at;

            $sections = [
                $this->section('Bills in this period', [
                    $this->col('number', 'Sale #'), $this->col('date', 'Date', 'datetime'), $this->col('payment', 'Payment'),
                    $this->col('status', 'Status'), $this->col('items', 'Items', 'int'), $this->col('total', 'Total', 'money'),
                ], $bills->take(100)->map(fn (Sale $s) => [
                    'number'  => $s->sale_number,
                    'date'    => $s->sold_at?->format('Y-m-d H:i'),
                    'payment' => $this->payment($s->payment_method),
                    'status'  => $s->status === Sale::STATUS_VOID ? 'Reverted' : 'Completed',
                    'items'   => (int) $s->items_count,
                    'total'   => round((float) $s->total, 2),
                ])->values()->all(), ['items', 'total']),
            ];
            if ($due->isNotEmpty()) {
                $sections[] = $this->section('Unpaid credit bills', [
                    $this->col('number', 'Sale #'), $this->col('date', 'Date', 'date'), $this->col('due_date', 'Due date', 'date'),
                    $this->col('total', 'Total', 'money'), $this->col('paid', 'Paid', 'money'), $this->col('due', 'Due', 'money'), $this->col('status', 'Status'),
                ], $due->map(fn (Sale $s) => [
                    'number' => $s->sale_number, 'date' => $s->sold_at?->toDateString(), 'due_date' => $s->credit_due_date?->toDateString(),
                    'total' => round((float) $s->total, 2), 'paid' => round((float) $s->amount_paid, 2), 'due' => $s->creditDue(),
                    'status' => $s->isCreditOverdue() ? 'Overdue' : 'Open',
                ])->values()->all(), ['total', 'paid', 'due']);
            }
            if ($myPlans->isNotEmpty()) {
                $sections[] = $this->section('Installment plans', [
                    $this->col('number', 'Plan #'), $this->col('product', 'Product'), $this->col('payable', 'Total payable', 'money'),
                    $this->col('paid', 'Paid', 'money'), $this->col('balance', 'Balance', 'money'), $this->col('next_due', 'Next due', 'date'), $this->col('status', 'Status'),
                ], $myPlans->map(function (InstallmentPlan $p) use ($today) {
                    $active = $p->status === InstallmentPlan::STATUS_ACTIVE;
                    $open = $p->schedule->filter(fn ($r) => $r->left() > self::TOLERANCE);
                    $late = $active && $open->contains(fn ($r) => $r->due_date->lt($today));

                    return [
                        'number' => $p->plan_number, 'product' => $p->product_name, 'payable' => round((float) $p->total_payable, 2),
                        'paid' => round((float) $p->amount_paid, 2),
                        'balance' => $p->status === InstallmentPlan::STATUS_CANCELLED ? 0.0 : round(max(0, (float) $p->total_payable - (float) $p->amount_paid), 2),
                        'next_due' => $active ? $open->first()?->due_date?->toDateString() : null,
                        'status' => $active ? ($late ? 'Overdue' : 'Active') : ucfirst((string) $p->status),
                    ];
                })->values()->all(), ['payable', 'paid', 'balance']);
            }
            if ($rentals->has($c->id)) {
                $sections[] = $this->section('Rentals out', [
                    $this->col('product', 'Item'), $this->col('qty', 'Qty', 'qty'), $this->col('rented', 'Rented', 'date'),
                    $this->col('due_back', 'Due back', 'date'), $this->col('status', 'Status'),
                ], $rentals->get($c->id)->map(fn (ProductRental $r) => [
                    'product' => $r->product?->name ?? '-', 'qty' => round((float) $r->quantity, 3), 'rented' => $r->rented_at?->toDateString(),
                    'due_back' => $r->due_at?->toDateString(), 'status' => $r->due_at && $today->gt($r->due_at) ? 'Overdue' : 'Out',
                ])->values()->all());
            }
            if ($cheques->has($c->id)) {
                $sections[] = $this->section('Cheques', [
                    $this->col('number', 'Cheque #'), $this->col('bank', 'Bank'), $this->col('date', 'Cheque date', 'date'),
                    $this->col('bill', 'Bill #'), $this->col('status', 'Status'), $this->col('amount', 'Amount', 'money'),
                ], $cheques->get($c->id)->map(fn (SaleCheque $q) => [
                    'number' => $q->cheque_number, 'bank' => $q->bank_name, 'date' => $q->cheque_date?->toDateString(), 'bill' => $q->sale?->sale_number,
                    'status' => $q->isDue() ? 'Due to claim' : $q->statusLabel(), 'amount' => round((float) $q->amount, 2),
                ])->values()->all(), ['amount']);
            }
            if ($subs->has($c->id)) {
                $sections[] = $this->section('Subscriptions', [
                    $this->col('product', 'Product'), $this->col('period', 'Period'), $this->col('price', 'Price', 'money'),
                    $this->col('next', 'Next billing', 'date'), $this->col('status', 'Status'),
                ], $subs->get($c->id)->map(fn (CustomerSubscription $x) => [
                    'product' => $x->product?->name ?? '-', 'period' => ucfirst((string) $x->recurring_period),
                    'price' => round((float) $x->price * (float) ($x->quantity ?: 1), 2), 'next' => $x->next_billing_at?->toDateString(),
                    'status' => $labels[$x->status] ?? ucfirst((string) $x->status),
                ])->values()->all());
            }

            return $this->record($c->id, $c->name, trim(($c->phone ?: '') . ($c->category ? ' · ' . $c->category->name : '')) ?: null,
                $c->created_at?->toDateString(), $creditDue + $planDue > self::TOLERANCE ? 'Owes money' : '',
                ['Owes', round($creditDue + $planDue, 2)], [
                    $this->field('Phone', $c->phone),
                    $this->field('Email', $c->email),
                    $this->field('Address', $c->address),
                    $this->field('Category', $c->category?->name),
                    $this->field('Type', ucfirst((string) ($c->customer_type ?: 'retail'))),
                    $this->field('Industry', $c->industry),
                    $this->field('Customer since', $c->created_at?->toDateString(), 'date'),
                    $this->field('Bills in this period', $done->count(), 'int'),
                    $this->field('Spent in this period', $spent, 'money'),
                    $this->field('Average bill', $done->count() ? round($spent / $done->count(), 2) : null, 'money'),
                    $this->field('Last purchase', $last?->toDateString(), 'date'),
                    $this->field('Credit due', $creditDue ?: null, 'money'),
                    $this->field('Installments due', $planDue ?: null, 'money'),
                    $this->field('Credit limit', $c->credit_limit, 'money'),
                ], $sections, $c->notes);
        })->all();
    }

    // ── Installment plans ────────────────────────────────────────────────

    private function planRecords(EloquentCollection $list): array
    {
        $list->load(['schedule', 'payments.user:id,name', 'customer:id,name,phone,email,address', 'sale:id,sale_number,sold_at,status', 'user:id,name']);
        $today = now()->startOfDay();

        return $list->map(function (InstallmentPlan $p) use ($today) {
            $active = $p->status === InstallmentPlan::STATUS_ACTIVE;
            $open = $p->schedule->filter(fn (InstallmentScheduleRow $r) => $r->left() > self::TOLERANCE);
            $late = $active ? $open->filter(fn ($r) => $r->due_date->lt($today)) : collect();
            $next = $active ? $open->first() : null;
            $paidCount = $p->schedule->count() - $open->count();
            $balance = $p->status === InstallmentPlan::STATUS_CANCELLED ? 0.0 : round(max(0, (float) $p->total_payable - (float) $p->amount_paid), 2);
            $status = $active ? ($late->isNotEmpty() ? 'Overdue' : 'Active') : ucfirst((string) $p->status);

            $schedule = $p->schedule->map(fn (InstallmentScheduleRow $r) => [
                'no'        => (int) $r->no,
                'due_date'  => $r->due_date?->toDateString(),
                'principal' => round((float) $r->principal, 2),
                'interest'  => round((float) $r->interest, 2) ?: null,
                'amount'    => round((float) $r->amount, 2),
                'paid'      => round((float) $r->paid_amount, 2),
                'left'      => round($r->left(), 2) ?: null,
                'paid_at'   => $r->paid_at?->toDateString(),
                'status'    => match (true) {
                    $r->left() <= self::TOLERANCE                            => 'Paid',
                    ! $active                                                 => ucfirst((string) $p->status),
                    $r->due_date->lt($today)                                  => 'Overdue',
                    (float) $r->paid_amount > self::TOLERANCE                 => 'Part paid',
                    $r->due_date->lte($today->copy()->addDays(7))             => 'Due soon',
                    default                                                   => 'Upcoming',
                },
            ])->values()->all();

            $payments = $p->payments->map(fn (InstallmentPayment $pay) => [
                'receipt' => $pay->receipt_number,
                'date'    => $pay->paid_at?->format('Y-m-d H:i'),
                'kind'    => $pay->kind === InstallmentPayment::KIND_DOWN_PAYMENT ? 'Down payment' : ucfirst(str_replace('_', ' ', (string) $pay->kind)),
                'method'  => $this->payment($pay->payment_method),
                'amount'  => round((float) $pay->amount, 2),
                'balance' => round((float) $pay->balance_after, 2),
                'by'      => $pay->user?->name,
                'notes'   => $pay->notes,
            ])->values()->all();

            [$formName, $formSections] = $this->formAnswers((array) ($p->customer_details ?? []));
            $extra = [$this->field('Application form', $formName)];

            return $this->record($p->id, $p->plan_number, ($p->customer?->name ?? 'Walk-in') . ' · ' . $p->product_name,
                $p->sale?->sold_at?->toDateString(), $status, ['Balance', $balance], array_merge([
                    $this->field('Customer', $p->customer?->name ?? 'Walk-in'),
                    $this->field('Phone', $p->customer?->phone),
                    $this->field('Address', $p->customer?->address),
                    $this->field('Product', $p->product_name),
                    $this->field('SKU', $p->product_sku),
                    $this->field('Bill', $p->sale?->sale_number),
                    $this->field('Sold', $p->sale?->sold_at?->format('Y-m-d H:i'), 'datetime'),
                    $this->field('Sold by', $p->user?->name),
                    $this->field('Cash price', $p->price, 'money'),
                    $this->field('Down payment', $p->down_payment, 'money'),
                    $this->field('Financed', $p->financed, 'money'),
                    $this->field('Interest', (float) $p->interest_total ?: null, 'money'),
                    $this->field('Total payable', $p->total_payable, 'money'),
                    $this->field('Installments', $p->installments . ' x ' . number_format((float) $p->per_installment, 2) . ', ' . strtolower((string) $p->frequency)),
                    $this->field('Paid installments', $paidCount . ' of ' . $p->schedule->count()),
                    $this->field('Paid so far', $p->amount_paid, 'money'),
                    $this->field('Balance', $balance, 'money'),
                    $this->field('Overdue', $late->isNotEmpty() ? round($late->sum(fn ($r) => $r->left()), 2) : null, 'money'),
                    $this->field('Late installments', $late->count() ?: null, 'int'),
                    $this->field('Next due', $next ? $next->due_date->toDateString() : null, 'date'),
                    $this->field('Next amount', $next ? round($next->left(), 2) : null, 'money'),
                    $this->field('First due', $p->first_due_date?->toDateString(), 'date'),
                    $this->field('Last due', $p->schedule->last()?->due_date?->toDateString(), 'date'),
                    $this->field('Completed', $p->completed_at?->toDateString(), 'date'),
                    $this->field('Cancelled', $p->cancelled_at?->toDateString(), 'date'),
                    $this->field('Offline ref', $p->offline_ref),
                ], $extra), [
                    $this->section('Payment schedule', [
                        $this->col('no', '#', 'int'), $this->col('due_date', 'Due date', 'date'), $this->col('principal', 'Principal', 'money'),
                        $this->col('interest', 'Interest', 'money'), $this->col('amount', 'Amount', 'money'), $this->col('paid', 'Paid', 'money'),
                        $this->col('left', 'Left', 'money'), $this->col('paid_at', 'Paid on', 'date'), $this->col('status', 'Status'),
                    ], $schedule, ['principal', 'interest', 'amount', 'paid', 'left']),
                    $this->section('Payments', [
                        $this->col('receipt', 'Receipt #'), $this->col('date', 'Date', 'datetime'), $this->col('kind', 'For'), $this->col('method', 'Method'),
                        $this->col('amount', 'Amount', 'money'), $this->col('balance', 'Balance after', 'money'), $this->col('by', 'Received by'),
                        $this->col('notes', 'Notes'),
                    ], $payments, ['amount']),
                    ...$formSections,
                ], $p->notes);
        })->all();
    }

    /**
     * A plan's application form (custom forms): [form name, sections]. A section asked
     * once is a Question / Answer table; a repeating one (guarantors...) has one row per entry.
     */
    private function formAnswers(array $details): array
    {
        $text = function ($v): ?string {
            if (is_array($v)) {
                $v = implode(', ', array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, $v), fn ($x) => $x !== null && $x !== ''));
            } elseif (is_bool($v)) {
                $v = $v ? 'Yes' : 'No';
            }

            return is_scalar($v) && trim((string) $v) !== '' ? (string) $v : null;
        };

        $sections = [];
        foreach ((array) ($details['sections'] ?? []) as $sec) {
            $entries = array_values(array_filter((array) ($sec['entries'] ?? []), 'is_array'));
            $title = (string) ($sec['title'] ?? 'Form');
            if (! $entries) {
                continue;
            }
            if (empty($sec['repeat'])) {
                $rows = [];
                foreach ($entries as $entry) {
                    foreach ($entry as $f) {
                        if (is_array($f) && ($answer = $text($f['value'] ?? null)) !== null) {
                            $rows[] = ['question' => (string) ($f['label'] ?? $f['key'] ?? ''), 'answer' => $answer];
                        }
                    }
                }
                if ($rows) {
                    $sections[] = $this->section($title, [$this->col('question', 'Question'), $this->col('answer', 'Answer')], $rows);
                }
                continue;
            }
            $columns = [];
            $rows = [];
            foreach ($entries as $entry) {
                $row = [];
                foreach ($entry as $f) {
                    $key = is_array($f) ? (string) ($f['key'] ?? '') : '';
                    if ($key === '') {
                        continue;
                    }
                    $columns[$key] ??= $this->col($key, (string) ($f['label'] ?? $key));
                    $row[$key] = $text($f['value'] ?? null);
                }
                if (array_filter($row)) {
                    $rows[] = $row;
                }
            }
            if ($rows) {
                $sections[] = $this->section($title, array_values($columns), $rows);
            }
        }

        return [isset($details['form_name']) ? (string) $details['form_name'] : null, $sections];
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function record($id, ?string $title, ?string $subtitle, ?string $date, string $status, array $amount, array $fields, array $sections, ?string $notes = null): array
    {
        return [
            'id'       => (string) $id,
            'title'    => (string) ($title ?: '-'),
            'subtitle' => $subtitle,
            'date'     => $date,
            'status'   => $status,
            'tone'     => $this->tone($status),
            'amount'   => ['label' => $amount[0], 'value' => $amount[1]],
            'fields'   => array_values(array_filter($fields)),
            'sections' => $sections,
            'notes'    => trim((string) $notes) ?: null,
        ];
    }

    private function field(string $label, $value, string $type = 'text'): ?array
    {
        if ($value === null || $value === '' || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (in_array($type, ['money', 'qty'], true)) {
            $value = round((float) $value, $type === 'qty' ? 3 : 2);
        }

        return ['label' => $label, 'value' => $value, 'type' => $type];
    }

    /** A table in a record; $sum: the columns added up in its Total row. */
    private function section(string $title, array $columns, array $rows, array $sum = []): array
    {
        $totals = [];
        if (count($rows) > 1) {
            foreach ($sum as $key) {
                $totals[$key] = round(array_sum(array_map(fn ($r) => (float) ($r[$key] ?? 0), $rows)), 3);
            }
        }
        // Leave out columns that are empty on every line (no serials, no discounts...)
        $columns = array_values(array_filter($columns, fn ($c) => collect($rows)->contains(fn ($r) => ($r[$c['key']] ?? null) !== null && ($r[$c['key']] ?? '') !== '')));

        return ['title' => $title, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals];
    }

    private function col(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }

    private function tone(string $status): string
    {
        return match (true) {
            in_array($status, ['Completed', 'Paid', 'Claimed', 'Accepted', 'Approved', 'Returned', 'Active', 'Converted'], true) => 'good',
            in_array($status, ['Overdue', 'Bounced', 'Reverted', 'Rejected', 'Expired', 'Cancelled', 'Owes money'], true) => 'bad',
            in_array($status, ['Pending', 'Due to claim', 'Credit due', 'Open', 'Draft', 'Sent', 'Pending approval', 'Paused', 'Trial', 'Processing', 'Confirmed'], true) => 'warn',
            default => '',
        };
    }

    private function payment(?string $method): ?string
    {
        if (! $method) {
            return null;
        }

        return self::SALE_PAYMENTS[$method] ?? Invoice::PAYMENT_METHODS[$method] ?? ucwords(str_replace('_', ' ', $method));
    }

    private function lineDiscount(?string $type, $value): ?string
    {
        if ((float) $value <= 0) {
            return null;
        }

        return in_array($type, ['pct', 'percent', 'percentage'], true) ? (float) $value . '%' : number_format((float) $value, 2);
    }

    private function periodWord(?string $period): string
    {
        return ['weekly' => 'week', 'monthly' => 'month', 'quarterly' => 'quarter', 'yearly' => 'year'][$period] ?? 'period';
    }
}
