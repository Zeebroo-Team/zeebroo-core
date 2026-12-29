<?php

namespace Modules\Restaurant\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Purchase\Models\ChequePayment;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Services\GoodsReceiveNoteService;
use Modules\Purchase\Services\GrnPaymentSettlementService;
use Modules\Restaurant\Models\MenuItem;

/**
 * GRNs of outsourced dishes. They are ordinary GRNs (same numbers, payments,
 * approval, Inventory > Goods Receive) whose lines are menu items.
 */
class OutsourceGrnService
{
    public function __construct(
        private readonly GoodsReceiveNoteService $grns,
        private readonly GrnPaymentSettlementService $payments,
        private readonly OutsourceStockService $stock,
    ) {}

    /** @param list<array{menu_item_id: int, quantity: float, unit_cost: float, expires_on?: ?string}> $items */
    public function create(Business $business, User $user, array $data, array $items): GoodsReceiveNote
    {
        $dishes = MenuItem::where('business_id', $business->id)->whereIn('id', array_column($items, 'menu_item_id'))->get()->keyBy('id');
        $day    = CarbonImmutable::parse($data['received_date'])->toDateString();

        $lines = [];
        foreach ($items as $row) {
            $dish = $dishes->get((int) $row['menu_item_id']);
            if (! $dish || ! $dish->is_outsourced || $dish->isCombo()) {
                throw ValidationException::withMessages(['items' => ($dish?->name ?? 'A dish') . ' is not an outsourced item.']);
            }
            $expires = $row['expires_on'] ?? null;
            if ($expires !== null && $expires < $day) {
                throw ValidationException::withMessages(['items' => "{$dish->name} expires before it was received. Check the dates."]);
            }
            $lines[] = [
                'menu_item_id'      => $dish->id,
                'item_name'         => $dish->name,
                'expires_on'        => $expires,
                'product_id'        => null,
                'quantity_received' => round((float) $row['quantity'], 3),
                'unit_cost'         => round((float) $row['unit_cost'], 2),
                'line_total'        => round(round((float) $row['quantity'], 3) * round((float) $row['unit_cost'], 2), 2),
            ];
        }

        // Free food: there is nothing to pay now
        if (array_sum(array_column($lines, 'line_total')) <= 0) {
            $data['payment_method'] = 'credit';
        }

        return $this->grns->createFromLines($business, $user, ['kind' => GoodsReceiveNote::KIND_OUTSOURCE] + $data, $lines);
    }

    /**
     * Send food back to the supplier: out of stock, and off the GRN's total.
     *
     * @param  list<array{id: int, quantity: float}>  $rows  GRN lines
     */
    public function returnItems(GoodsReceiveNote $grn, array $rows): GoodsReceiveNote
    {
        return DB::transaction(function () use ($grn, $rows) {
            $grn = GoodsReceiveNote::whereKey($grn->id)->lockForUpdate()->firstOrFail();
            if (! $grn->isOutsourced() || ! $grn->stock_applied) {
                throw ValidationException::withMessages(['items' => 'Nothing on this GRN can be returned.']);
            }

            $value = 0.0;
            foreach (collect($rows)->sortBy('id') as $row) {
                $line     = $grn->items()->whereKey((int) $row['id'])->lockForUpdate()->first();
                $quantity = round((float) $row['quantity'], 3);
                if (! $line || $quantity <= 0) {
                    throw ValidationException::withMessages(['items' => 'Choose what to return.']);
                }
                $this->stock->takeForReturn($grn, $line, $quantity);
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
}
