<?php

namespace Modules\Purchase\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Purchase\Models\ChequePayment;
use Modules\Purchase\Models\GoodsReceiveNote;

/**
 * What the GRNs without products share: outsourced dishes of the Restaurant and items of the Hotel.
 * They are ordinary GRNs (same numbers, payments, approval, Inventory > Goods Receive) with their own kind.
 */
class KindGrnService
{
    public function __construct(private readonly GoodsReceiveNoteService $grns, private readonly GrnPaymentSettlementService $payments) {}

    public function listRules(): array
    {
        return [
            'q'           => ['nullable', 'string', 'max:120'],
            'payment'     => ['nullable', Rule::in(['all', 'paid', 'partial', 'due'])],
            'supplier_id' => ['nullable', 'integer'],
            'from'        => ['nullable', 'date_format:Y-m-d'],
            'to'          => ['nullable', 'date_format:Y-m-d'],
            'page'        => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** Everything of a new GRN except its lines. */
    public function createRules(Business $business): array
    {
        return [
            'supplier_id'        => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('business_id', $business->id)],
            'branch_id'          => ['nullable', 'integer', Rule::exists('branches', 'id')->where('business_id', $business->id)],
            'received_date'      => ['required', 'date_format:Y-m-d'],
            'reference'          => ['nullable', 'string', 'max:120'],
            'notes'              => ['nullable', 'string', 'max:5000'],
            'payment_method'     => ['required', Rule::in(['cash', 'credit', 'cheque'])],
            'payment_reference'  => ['nullable', 'string', 'max:120'],
            'cheque_due_date'    => ['nullable', 'date'],
            'payment_option'     => ['nullable', Rule::in(['full', 'partial'])],
            'pay_amount'         => ['required_if:payment_option,partial', 'nullable', 'numeric', 'min:0.01'],
            'deduct_account_id'  => ['nullable', 'integer'],
            'payment_terms_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'items'              => ['required', 'array', 'min:1', 'max:200'],
        ];
    }

    /** Newest first, with totals of everything the filters match. @param array $f see listRules() @param bool $clamp a page after the last one gives the last one */
    public function list(Business $business, string $kind, array $f, int $size, bool $clamp): array
    {
        $query = GoodsReceiveNote::where('business_id', $business->id)->where('kind', $kind)
            ->when($f['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($f['from'] ?? null, fn ($q, $day) => $q->whereDate('received_date', '>=', $day))
            ->when($f['to'] ?? null, fn ($q, $day) => $q->whereDate('received_date', '<=', $day));
        if (($text = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%' . addcslashes($text, '%_\\') . '%';
            $query->where(fn ($q) => $q->where('grn_number', 'like', $like)->orWhere('reference', 'like', $like)
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like))
                ->orWhereHas('items', fn ($i) => $i->where('item_name', 'like', $like)));
        }

        // Nothing is owed for a GRN that was rejected
        $due = fn (GoodsReceiveNote $g) => $g->approval_status === 'rejected' ? 0.0 : $g->amountOutstanding();
        $all = $query->withSum('ledgerTransactions as ledger_paid_total', 'amount')->orderByDesc('received_date')->orderByDesc('id')->get()
            ->filter(fn (GoodsReceiveNote $g) => match ($f['payment'] ?? 'all') {
                'paid'    => $g->paymentStatus() === GrnPaymentSettlementService::STATUS_PAID_FULL,
                'partial' => $due($g) > 0 && $g->paymentStatus() === GrnPaymentSettlementService::STATUS_PAID_PARTIAL,
                'due'     => $due($g) > 0,
                default   => true,
            })->values();

        $pages = max(1, (int) ceil($all->count() / $size));
        $page  = (int) ($f['page'] ?? 1);
        $page  = $clamp ? min($page, $pages) : $page;
        $rows  = $all->forPage($page, $size)->values()->load(['supplier', 'items']);

        return [
            'data' => $rows->map(fn (GoodsReceiveNote $g) => [
                'id'              => (int) $g->id,
                'grn_number'      => $g->grn_number,
                'received_date'   => $g->received_date?->toDateString(),
                'supplier_name'   => $g->supplier?->name,
                'items'           => $g->items->map(fn ($i) => ['name' => $i->item_name, 'quantity' => (float) $i->quantity_received])->values(),
                'total'           => round((float) $g->total, 2),
                'outstanding'     => $due($g),
                'payment_status'  => $g->paymentStatus(),
                'approval_status' => $g->approval_status,
            ])->values(),
            'meta' => [
                'count'       => $all->count(),
                'total'       => round($all->reject(fn ($g) => $g->approval_status === 'rejected')->sum(fn ($g) => (float) $g->total), 2),
                'outstanding' => round($all->sum($due), 2),
                'page'        => $page,
                'pages'       => $pages,
                'per_page'    => $size,
            ],
        ];
    }

    /**
     * Send things back to the supplier: out of stock, and off the GRN's total.
     *
     * @param  list<array{id: int, quantity: float}>  $rows  GRN lines
     * @param  Closure(GoodsReceiveNote, \Modules\Purchase\Models\GoodsReceiveNoteItem, float): void  $take  takes it out of the stock, or refuses
     */
    public function returnItems(GoodsReceiveNote $grn, string $kind, array $rows, Closure $take): GoodsReceiveNote
    {
        return DB::transaction(function () use ($grn, $kind, $rows, $take) {
            $grn = GoodsReceiveNote::whereKey($grn->id)->lockForUpdate()->firstOrFail();
            if ($grn->kind !== $kind || ! $grn->stock_applied) {
                throw ValidationException::withMessages(['items' => 'Nothing on this GRN can be returned.']);
            }

            $value = 0.0;
            foreach (collect($rows)->sortBy('id') as $row) {
                $line     = $grn->items()->whereKey((int) $row['id'])->lockForUpdate()->first();
                $quantity = round((float) $row['quantity'], 3);
                if (! $line || $quantity <= 0) {
                    throw ValidationException::withMessages(['items' => 'Choose what to return.']);
                }
                $take($grn, $line, $quantity);
                $line->update(['quantity_returned' => round((float) $line->quantity_returned + $quantity, 3)]);
                $value += $quantity * (float) $line->unit_cost;
            }

            $grn->returned_total = round((float) $grn->returned_total + $value, 2);
            $this->grns->recalculateTotals($grn);

            // A cheque already written can't be more than what is owed now
            $cheques = (float) $grn->chequePayments()->where('status', ChequePayment::STATUS_PENDING)->sum('amount');
            if ($cheques > $this->payments->amountOutstanding($grn) + 0.005) {
                throw ValidationException::withMessages(['items' => 'A cheque for this GRN is not cleared yet, and it is more than what would be left to pay. Clear the cheque first.']);
            }

            return $grn;
        });
    }

    /** The answer after a return. */
    public function returned(GoodsReceiveNote $grn): array
    {
        return [
            'id'              => (int) $grn->id,
            'returned_total'  => round((float) $grn->returned_total, 2),
            'total'           => round((float) $grn->total, 2),
            'outstanding'     => $this->payments->amountOutstanding($grn),
            'supplier_credit' => $grn->supplierCredit(),
        ];
    }
}
