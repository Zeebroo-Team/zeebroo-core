<?php

namespace Modules\Hotel\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelBookingCharge;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelStockMove;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Models\GoodsReceiveNoteItem;

/**
 * Stock of the services and items. The number of an item is what is in the hotel now, without what guests borrowed.
 * An item without tracking is skipped everywhere. The front desk is never stopped by the stock: when the number says 0
 * but somebody has the item in the hand, the number was wrong, so it stays 0.
 */
class HotelStockService
{
    /**
     * Turn tracking on or off. Turning it on starts with the number that is in the hotel now.
     *
     * @param array{track_stock: bool, stock?: ?int, low_stock?: ?int} $data
     */
    public function setUp(HotelChargeItem $item, array $data, ?string $by): void
    {
        $starts = $data['track_stock'] && ! $item->track_stock;
        $item->fill(['track_stock' => $data['track_stock'], 'low_stock' => $data['low_stock'] ?? null] + ($starts ? ['stock' => 0] : []))->save();
        if ($starts) {
            $this->move($item->id, 'start', (int) ($data['stock'] ?? 0), by: $by);
            $item->refresh();
        }
    }

    /** Added, removed or counted by hand. */
    public function adjust(Business $business, int $itemId, string $type, int $quantity, ?string $reason, ?string $by): void
    {
        DB::transaction(function () use ($business, $itemId, $type, $quantity, $reason, $by): void {
            $item = HotelChargeItem::where('business_id', $business->id)->lockForUpdate()->findOrFail($itemId);
            if (! $item->track_stock) {
                $this->fail('quantity', 'The stock of this item is not tracked. Turn on Track stock first.');
            }
            if ($type === 'remove' && $quantity > $item->stock) {
                $this->fail('quantity', "Only {$item->stock} in the hotel.");
            }
            if ($type === 'add' && $item->stock + $quantity > HotelChargeItem::STOCK_MAX) {
                $this->fail('quantity', 'This number is too high.');
            }
            $this->move($item->id, $type, match ($type) { 'add' => $quantity, 'remove' => -$quantity, 'count' => $quantity - $item->stock }, $quantity, $reason, by: $by);
        });
    }

    /** It left the hotel's stock: to a guest who borrows it (give) or keeps it (use). */
    public function take(?int $itemId, string $type, int $quantity, ?string $room, ?string $by): void
    {
        $this->move($itemId, $type, -$quantity, $quantity, room: $room, by: $by);
    }

    public function giveBack(?int $itemId, int $quantity, ?string $room, ?string $by): void
    {
        $this->move($itemId, 'return', $quantity, $quantity, room: $room, by: $by);
    }

    /** A guest lost it or broke it. It was out already, so only the history gets a line. @param ?int $chargeId what the guest pays for it */
    public function lose(?int $itemId, int $quantity, ?string $room, ?string $by, ?int $chargeId = null): void
    {
        $this->move($itemId, 'lost', 0, $quantity, room: $room, by: $by, more: ['charge_id' => $chargeId]);
    }

    // ── Purchases ───────────────────────────────────────────────────────────

    /** The items of a purchase came in. Called when the GRN is saved, or later when it is approved. */
    public function receive(GoodsReceiveNote $grn): void
    {
        foreach ($grn->items as $line) {
            if ((float) $line->unit_cost > 0) { // a free one says nothing about the price
                HotelChargeItem::whereKey($line->hotel_item_id)->update(['cost' => $line->unit_cost]);
            }
            $this->move($line->hotel_item_id, 'buy', (int) $line->quantity_received, reason: $this->origin($grn), by: auth()->user()?->name, more: ['unit_cost' => $line->unit_cost]);
        }
    }

    public function sendBack(GoodsReceiveNote $grn, GoodsReceiveNoteItem $line, int $quantity, ?string $by): void
    {
        $this->move($line->hotel_item_id, 'sent_back', -$quantity, reason: $this->origin($grn), by: $by, more: ['unit_cost' => $line->unit_cost]);
    }

    private function origin(GoodsReceiveNote $grn): string
    {
        return mb_substr(implode(', ', array_filter([$grn->grn_number, $grn->supplier?->name])), 0, 200);
    }

    // ── The bill ────────────────────────────────────────────────────────────

    /** A charge of a guest who is in the hotel. Found by its name, as typed or chosen on the bill. Once per charge. */
    public function takeCharge(HotelBooking $booking, HotelBookingCharge $charge, ?string $by, ?int $itemId = null): void
    {
        if ($charge->item_id) {
            return;
        }
        $item = HotelChargeItem::where('business_id', $booking->business_id)->where('track_stock', true)
            ->when($itemId, fn (Builder $q) => $q->whereKey($itemId), fn (Builder $q) => $q->where('kind', 'paid')->whereRaw('LOWER(name) = ?', [mb_strtolower($charge->name)]))
            ->first();
        if ($item) {
            $charge->forceFill(['item_id' => $item->id])->save();
            $this->move($item->id, 'bill', -$this->whole($charge), $this->whole($charge), room: $charge->room_name, by: $by);
        }
    }

    /** Charges that were added to the booking before the guest came. Nothing was taken for them yet. */
    public function takeCharges(HotelBooking $booking): void
    {
        $booking->charges->each(fn (HotelBookingCharge $c) => $this->takeCharge($booking, $c, null));
    }

    public function undoCharge(HotelBookingCharge $charge, ?string $reason, ?string $by): void
    {
        $this->move($charge->item_id, 'bill_undo', $this->whole($charge), $this->whole($charge), $reason, $charge->room_name, $by);
    }

    // ── Reading ─────────────────────────────────────────────────────────────

    /** How many guests have now. @param list<int> $itemIds @return array<int, int> by item id */
    public function withGuests(array $itemIds): array
    {
        return $itemIds ? HotelGuestRequest::whereIn('item_id', $itemIds)->where('status', 'given')
            ->groupBy('item_id')->selectRaw('item_id, SUM(quantity) as n')->pluck('n', 'item_id')->map(fn ($n) => (int) $n)->all() : [];
    }

    public function history(HotelChargeItem $item): Builder
    {
        return HotelStockMove::where('business_id', $item->business_id)->where('item_id', $item->id)->orderByDesc('id');
    }

    /** @param array{unit_cost?: string, charge_id?: ?int} $more */
    private function move(?int $itemId, string $type, int $change, ?int $quantity = null, ?string $reason = null, ?string $room = null, ?string $by = null, array $more = []): void
    {
        if (! $itemId) {
            return;
        }
        DB::transaction(function () use ($itemId, $type, $change, $quantity, $reason, $room, $by, $more): void {
            $item = HotelChargeItem::where('track_stock', true)->lockForUpdate()->find($itemId);
            if (! $item) {
                return;
            }
            $before = $item->stock;
            $item->update(['stock' => max(0, $before + $change)]);
            HotelStockMove::create($more + [
                'business_id' => $item->business_id, 'item_id' => $item->id, 'item_name' => $item->name, 'type' => $type,
                'change' => $item->stock - $before, 'quantity' => $quantity ?? abs($change), 'stock_after' => $item->stock,
                'reason' => $reason, 'room_name' => $room, 'user_name' => $by, 'unit_cost' => $item->cost,
            ]);
        });
    }

    /** Half a bottle on the bill is still one bottle out of the stock. */
    private function whole(HotelBookingCharge $charge): int
    {
        return (int) ceil((float) $charge->quantity);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
