<?php

namespace Modules\Restaurant\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Services\GoodsReceiveNoteService;
use Modules\Purchase\Services\KindGrnService;
use Modules\Restaurant\Models\MenuItem;

/**
 * GRNs of outsourced dishes. They are ordinary GRNs (same numbers, payments,
 * approval, Inventory > Goods Receive) whose lines are menu items.
 */
class OutsourceGrnService
{
    public function __construct(
        private readonly GoodsReceiveNoteService $grns,
        private readonly KindGrnService $kinds,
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
        return $this->kinds->returnItems($grn, GoodsReceiveNote::KIND_OUTSOURCE, $rows, $this->stock->takeForReturn(...));
    }
}
