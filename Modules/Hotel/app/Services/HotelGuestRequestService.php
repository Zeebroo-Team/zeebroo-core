<?php

namespace Modules\Hotel\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelStay;

/** What guests in the rooms ask for. A paid service goes on the bill when it is done, never before. */
class HotelGuestRequestService
{
    /** Finished requests for an older app, which does not know about pages. */
    public const DONE_SHOWN = 100;

    /** What a guest wrote without choosing an item. */
    public const OTHER = 'Other request';

    public function __construct(private readonly HotelBillService $bills, private readonly HotelStockService $stock) {}

    /** The oldest is first: that guest waits longest. @return Collection<int, HotelGuestRequest> */
    public function open(Business $business, string $status): Collection
    {
        return $this->query($business)->where('status', $status)->orderBy('id')->get();
    }

    /** Done, lost and cancelled, the last one first. Found by room, guest, item or note. */
    public function closed(Business $business, string $q = ''): Builder
    {
        return $this->query($business)->whereIn('status', ['done', 'lost', 'cancelled'])
            ->when($q !== '', function (Builder $all) use ($q): void {
                $like = '%'.addcslashes($q, '%_\\').'%';
                $all->where(fn (Builder $w) => $w->where('room_name', 'like', $like)->orWhere('name', 'like', $like)->orWhere('note', 'like', $like)
                    ->orWhereHas('booking', fn (Builder $b) => $b->where(fn (Builder $g) => $g->where('guest_name', 'like', $like)
                        ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', $like)))));
            })
            ->orderByDesc('closed_at')->orderByDesc('id');
    }

    /** Rooms with a guest in them now. @return Collection<int, HotelStay> */
    public function stays(Business $business): Collection
    {
        return HotelStay::with(['booking.customer', 'room'])->whereNull('left_on')
            ->whereHas('booking', fn ($q) => $q->where('business_id', $business->id)->where('status', 'checked_in'))
            ->get()->sortBy('room_name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    public function waiting(Business $business): int
    {
        return HotelGuestRequest::where('business_id', $business->id)->where('status', 'waiting')->count();
    }

    /** @param list<array{item_id: int, quantity: int}> $items one request is saved for each */
    public function ask(Business $business, int $stayId, array $items, ?string $note, ?string $by): void
    {
        $this->create($business, $stayId, $items, $note, ['asked_by' => $by]);
    }

    /**
     * Sent by the guest from the guest page. Without items the note is the request.
     *
     * @param list<array{item_id: int, quantity: int}> $items
     * @param int $max how many new requests one guest can have
     */
    public function askFromRoom(Business $business, int $stayId, array $items, ?string $note, int $max): void
    {
        $this->create($business, $stayId, $items, $note, ['asked_by' => 'Guest', 'from_guest' => true], $max);
    }

    /** Somebody of the hotel has seen the request of the guest and takes care of it. */
    public function accept(Business $business, int $id, ?string $by): void
    {
        $this->locked($business, function () use ($business, $id, $by): void {
            $request = $this->find($business, $id);
            $this->ensure($request, 'waiting');
            if (! $request->isNew()) {
                $this->fail('request', 'This request was accepted already.');
            }
            $request->update(['accepted_at' => now(), 'accepted_by' => $by]);
        });
    }

    /** @param array<string, mixed> $from who asked */
    private function create(Business $business, int $stayId, array $items, ?string $note, array $from, ?int $max = null): void
    {
        $this->locked($business, function () use ($business, $stayId, $items, $note, $from, $max): void {
            $stay = HotelStay::with('booking')->whereHas('booking', fn ($q) => $q->where('business_id', $business->id))->findOrFail($stayId);
            if ($stay->left_on || $stay->booking->status !== 'checked_in') {
                $this->fail('stay_id', 'This guest is not in the room any more. Choose another room.');
            }
            if ($max !== null && HotelGuestRequest::where('stay_id', $stay->id)->fromRoomAndNew()->count() + max(1, count($items)) > $max) {
                $this->fail('items', 'You have many open requests. Please wait for an answer, or call reception.');
            }
            $own = ['business_id' => $business->id, 'booking_id' => $stay->booking_id, 'stay_id' => $stay->id, 'room_name' => $stay->room_name, 'note' => $note, 'status' => 'waiting'] + $from;
            if (! $items) {
                HotelGuestRequest::create($own + ['name' => self::OTHER, 'kind' => 'free', 'price' => 0, 'quantity' => 1]);
            }
            $known = HotelChargeItem::where('business_id', $business->id)->whereIn('id', array_column($items, 'item_id'))->get()->keyBy('id');
            foreach ($items as $line) {
                $item = $known->get((int) $line['item_id']) ?? $this->fail('items', 'One of the items was deleted. Close this window and try again.');
                if ($max !== null && $item->track_stock && $line['quantity'] > $item->stock) { // only guests are stopped, the staff know better
                    $this->fail('items', $item->stock > 0 ? "{$item->name}: only {$item->stock} left. Ask for less, or call reception." : "{$item->name} is not available now. Please call reception.");
                }
                HotelGuestRequest::create($own + [
                    'item_id' => $item->id, 'name' => $item->name, 'kind' => $item->kind, 'price' => $item->kind === 'free' ? 0 : $item->price,
                    'quantity' => $line['quantity'],
                ]);
            }
        });
    }

    /** The guest has the iron now. */
    public function give(Business $business, int $id, ?string $by): void
    {
        $this->locked($business, function () use ($business, $id, $by): void {
            $request = $this->find($business, $id);
            if ($request->kind !== 'lend') {
                $this->fail('request', 'The guest keeps this item. Click Done instead.');
            }
            $this->ensure($request, 'waiting');
            $request->update(['status' => 'given', 'given_at' => now(), 'given_by' => $by]);
            $this->stock->take($request->item_id, 'give', $request->quantity, $request->roomName(), $by);
        });
    }

    /**
     * A paid service is done and goes on the bill, a free item is with the guest, or a borrowed one is back.
     *
     * @param array{price?: float|string|null, quantity?: ?int} $data the real price of a paid service, when it is another one than on the list
     */
    public function finish(Business $business, int $id, array $data, string $today, ?string $by): void
    {
        $this->locked($business, function () use ($business, $id, $data, $today, $by): void {
            $request = $this->find($business, $id);
            if ($request->kind === HotelGuestRequest::FOOD) {
                $this->fail('request', 'Accept or decline this food order.');
            }
            if ($request->kind === HotelGuestRequest::TOUR) {
                $this->fail('request', 'Accept or decline this tour or taxi.');
            }
            $this->ensure($request, $request->kind === 'lend' ? 'given' : 'waiting');
            if ($request->kind === 'paid') {
                $request->price = $data['price'] ?? $request->price;
                $request->quantity = $data['quantity'] ?? $request->quantity;
                $this->charge($business, $request, $request->name, (float) $request->price, $request->quantity, $today, $by, $request->item_id);
            }
            if ($request->kind === 'lend') {
                $this->stock->giveBack($request->item_id, $request->quantity, $request->roomName(), $by);
            } elseif ((float) $request->charged <= 0) { // what goes on the bill is taken there
                $this->stock->take($request->item_id, 'use', $request->quantity, $request->roomName(), $by);
            }
            $this->close($request, 'done', $by);
        });
    }

    /**
     * A borrowed item does not come back, or comes back broken. The guest pays for it, or not: price 0.
     *
     * @param int $quantity how many are lost; the others came back
     */
    public function lose(Business $business, int $id, float $price, int $quantity, string $today, ?string $by): void
    {
        $this->locked($business, function () use ($business, $id, $price, $quantity, $today, $by): void {
            $request = $this->find($business, $id);
            $this->ensure($request, 'given');
            if ($quantity > $request->quantity) {
                $this->fail('quantity', "The guest has only {$request->quantity} of these.");
            }
            $end = ' (lost or damaged)';
            $charge = $this->charge($business, $request, mb_substr($request->name, 0, 80 - mb_strlen($end)).$end, $price, $quantity, $today, $by);
            $this->stock->lose($request->item_id, $quantity, $request->roomName(), $by, $charge);
            if ($quantity < $request->quantity) {
                $this->stock->giveBack($request->item_id, $request->quantity - $quantity, $request->roomName(), $by);
            }
            $this->close($request, 'lost', $by);
        });
    }

    /** Refused when the bill is closed: then nothing is saved on the request either. @return ?int the charge on the bill */
    private function charge(Business $business, HotelGuestRequest $request, string $name, float $price, int $quantity, string $today, ?string $by, ?int $itemId = null): ?int
    {
        $total = round($price * $quantity, 2);
        if ($total > 0) {
            $booking = $this->bills->addCharge($business, $request->booking_id, ['name' => $name, 'price' => $price, 'quantity' => $quantity, 'stay_id' => $request->stay_id, 'item_id' => $itemId], $today, $by);
        }
        $request->charged = $total;

        return isset($booking) ? (int) $booking->charges()->max('id') : null; // the newest one is ours
    }

    public function cancel(Business $business, int $id, ?string $by): void
    {
        $this->locked($business, function () use ($business, $id, $by): void {
            $request = $this->find($business, $id);
            $this->ensure($request, 'waiting');
            $this->close($request, 'cancelled', $by);
        });
    }

    private function close(HotelGuestRequest $request, string $status, ?string $by): void
    {
        $room = $request->roomName(); // before the status changes
        $request->fill(['status' => $status, 'room_name' => $room, 'closed_at' => now(), 'closed_by' => $by])->save();
    }

    private function query(Business $business): Builder
    {
        return HotelGuestRequest::with(['booking.customer', 'stay.room', 'item'])->where('business_id', $business->id);
    }

    private function find(Business $business, int $id): HotelGuestRequest
    {
        return HotelGuestRequest::with('stay')->where('business_id', $business->id)->findOrFail($id);
    }

    private function ensure(HotelGuestRequest $request, string $status): void
    {
        if ($request->status !== $status) {
            $this->fail('request', match ($request->status) {
                'waiting'   => 'This item was not given to the guest yet.',
                'given'     => 'The guest has this item already.',
                'cancelled' => 'This request was cancelled already.',
                'lost'      => 'This item is marked as lost or damaged already.',
                default     => 'This request is done already.',
            });
        }
    }

    /** One change at a time per hotel, so two PCs never put the same laundry on the bill twice. */
    private function locked(Business $business, \Closure $change): void
    {
        DB::transaction(function () use ($business, $change): void {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $change();
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
