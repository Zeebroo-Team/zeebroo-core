<?php

namespace Modules\Hotel\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Models\GoodsReceiveNoteItem;
use Modules\Purchase\Services\GoodsReceiveNoteService;
use Modules\Purchase\Services\KindGrnService;

/**
 * Buying umbrellas, towels and soft drinks for the hotel. Each purchase is a GRN with hotel items as its lines.
 * Without a supplier there is nobody to owe, so it is paid in full at once.
 */
class HotelPurchaseService
{
    public function __construct(private readonly GoodsReceiveNoteService $grns, private readonly KindGrnService $kinds, private readonly HotelStockService $stock) {}

    /** @param list<array{item_id: int, quantity: int, unit_cost: float}> $rows */
    public function create(Business $business, User $user, array $data, array $rows): GoodsReceiveNote
    {
        $items = HotelChargeItem::where('business_id', $business->id)->whereIn('id', array_column($rows, 'item_id'))->get()->keyBy('id');
        $lines = [];
        foreach ($rows as $row) {
            $item = $items->get((int) $row['item_id']) ?? $this->fail('One of the items was deleted. Close this window and try again.');
            if (! $item->track_stock) {
                $this->fail("The stock of {$item->name} is not tracked. Turn on Track stock first.");
            }
            $quantity = (int) $row['quantity'];
            if ($item->stock + $quantity > HotelChargeItem::STOCK_MAX) {
                $this->fail("The number of {$item->name} is too high.");
            }
            $cost = round((float) $row['unit_cost'], 2);
            $lines[] = [
                'hotel_item_id' => $item->id, 'item_name' => $item->name, 'product_id' => null,
                'quantity_received' => $quantity, 'unit_cost' => $cost, 'line_total' => round($quantity * $cost, 2),
            ];
        }

        if (array_sum(array_column($lines, 'line_total')) <= 0) {
            $data['payment_method'] = 'credit'; // it was free: there is nothing to pay now
        } elseif (empty($data['supplier_id']) && ($data['payment_method'] === 'credit' || ($data['payment_option'] ?? 'full') === 'partial')) {
            throw ValidationException::withMessages(['supplier_id' => 'Choose a supplier to pay later. Without a supplier it must be paid in full now.']);
        }

        return $this->grns->createFromLines($business, $user, ['kind' => GoodsReceiveNote::KIND_HOTEL] + $data, $lines);
    }

    /** How many of a line can still go back: not more than what is in the hotel now. */
    public function returnable(GoodsReceiveNote $grn, GoodsReceiveNoteItem $line): int
    {
        $item = HotelChargeItem::where('business_id', $grn->business_id)->find($line->hotel_item_id);

        return $grn->stock_applied && $grn->supplier_id ? max(0, min((int) $line->quantity_received - (int) $line->quantity_returned, (int) $item?->inStock())) : 0;
    }

    /** @param list<array{id: int, quantity: int}> $rows GRN lines */
    public function returnItems(GoodsReceiveNote $grn, array $rows, ?string $by): GoodsReceiveNote
    {
        return $this->kinds->returnItems($grn, GoodsReceiveNote::KIND_HOTEL, $rows, function (GoodsReceiveNote $grn, GoodsReceiveNoteItem $line, float $quantity) use ($by): void {
            HotelChargeItem::whereKey($line->hotel_item_id)->lockForUpdate()->first();
            $most = $this->returnable($grn, $line);
            if ($quantity > $most) {
                $this->fail("Only {$most} x {$line->item_name} can be returned.");
            }
            $this->stock->sendBack($grn, $line, (int) $quantity, $by);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['items' => $message]);
    }
}
