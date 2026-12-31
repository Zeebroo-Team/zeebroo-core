<?php

namespace Modules\Hotel\Services;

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
    /** Finished requests on the list; older ones stay in the database. */
    public const DONE_SHOWN = 100;

    public function __construct(private readonly HotelBillService $bills) {}

    /** The oldest is first: that guest waits longest. @return Collection<int, HotelGuestRequest> */
    public function open(Business $business, string $status): Collection
    {
        return $this->query($business)->where('status', $status)->orderBy('id')->get();
    }

    /** Done and cancelled. @return Collection<int, HotelGuestRequest> */
    public function closed(Business $business): Collection
    {
        return $this->query($business)->whereIn('status', ['done', 'cancelled'])
            ->orderByDesc('closed_at')->orderByDesc('id')->limit(self::DONE_SHOWN)->get();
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
        $this->locked($business, function () use ($business, $stayId, $items, $note, $by): void {
            $stay = HotelStay::with('booking')->whereHas('booking', fn ($q) => $q->where('business_id', $business->id))->findOrFail($stayId);
            if ($stay->left_on || $stay->booking->status !== 'checked_in') {
                $this->fail('stay_id', 'This guest is not in the room any more. Choose another room.');
            }
            $known = HotelChargeItem::where('business_id', $business->id)->whereIn('id', array_column($items, 'item_id'))->get()->keyBy('id');
            foreach ($items as $line) {
                $item = $known->get((int) $line['item_id']) ?? $this->fail('items', 'One of the items was deleted. Close this window and try again.');
                HotelGuestRequest::create([
                    'business_id' => $business->id, 'booking_id' => $stay->booking_id, 'stay_id' => $stay->id, 'room_name' => $stay->room_name,
                    'name' => $item->name, 'kind' => $item->kind, 'price' => $item->kind === 'paid' ? $item->price : 0,
                    'quantity' => $line['quantity'], 'note' => $note, 'status' => 'waiting', 'asked_by' => $by,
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
            $this->ensure($request, $request->kind === 'lend' ? 'given' : 'waiting');
            if ($request->kind === 'paid') {
                $request->price = $data['price'] ?? $request->price;
                $request->quantity = $data['quantity'] ?? $request->quantity;
                $total = round((float) $request->price * $request->quantity, 2);
                if ($total > 0) {
                    // Refused when the bill is closed: then nothing is saved here either
                    $this->bills->addCharge($business, $request->booking_id, [
                        'name' => $request->name, 'price' => $request->price, 'quantity' => $request->quantity, 'stay_id' => $request->stay_id,
                    ], $today, $by);
                }
                $request->charged = $total;
            }
            $this->close($request, 'done', $by);
        });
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

    private function query(Business $business)
    {
        return HotelGuestRequest::with(['booking.customer', 'stay.room'])->where('business_id', $business->id);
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
