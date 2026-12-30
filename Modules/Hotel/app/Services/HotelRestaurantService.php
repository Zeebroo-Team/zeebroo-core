<?php

namespace Modules\Hotel\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Models\HotelRestaurantBill;
use Modules\Hotel\Models\HotelStay;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Services\OrderService;

/**
 * Restaurant bills that go to a guest's room. The order is closed without a sale: no money
 * moves until check-out, when it becomes one line of the hotel sale.
 */
class HotelRestaurantService
{
    public function __construct(private readonly OrderService $orders) {}

    /** @return Collection<int, array{stay_id: int, room_name: string, guest: string}> rooms with a guest in them now */
    public function rooms(Business $business): Collection
    {
        return $this->inHouse($business)->get()->map(fn (HotelStay $s) => [
            'stay_id'   => (int) $s->id,
            'room_name' => $s->room_name,
            'guest'     => $s->guestName(),
        ])->sortBy('room_name', SORT_NATURAL)->values();
    }

    /** The stay of a guest who is in the room now. */
    public function guestIn(Business $business, int $stayId): HotelStay
    {
        return $this->inHouse($business)->find($stayId)
            ?? $this->fail('stay_id', 'This guest is not in the room any more. Choose another room.');
    }

    /** Room service that is not paid yet must be settled before the guest leaves, or the hotel never gets the money. */
    public function ensureNothingOpen(HotelBooking $booking): void
    {
        $open = $this->openOrders($booking->stays->pluck('id')->all())->orderBy('id')->get(['order_number', 'room_name']);
        if ($open->isNotEmpty()) {
            $this->fail('status', 'Room service is not paid yet: '.$open->map(fn (Order $o) => "{$o->order_number} (".Order::roomLabel((string) $o->room_name).')')->implode(', ')
                .'. In Restaurant POS, charge it to the room, take payment or cancel it first.');
        }
    }

    /** The guest got another room: food that is on its way goes there. */
    public function moveOrders(HotelStay $stay): void
    {
        $this->openOrders([$stay->id])->update(['room_name' => $stay->room_name]);
    }

    /** @param list<int> $stayIds */
    private function openOrders(array $stayIds)
    {
        return Order::whereIn('hotel_stay_id', $stayIds)->whereNotIn('status', OrderService::CLOSED_STATUSES);
    }

    /**
     * Put a whole restaurant bill (one or more orders) on the bill of the guest in this room.
     *
     * @param list<int> $orderIds
     * @param float $total what the cashier saw
     */
    public function charge(Business $business, array $orderIds, int $stayId, float $total, string $today, ?string $by): HotelStay
    {
        return DB::transaction(function () use ($business, $orderIds, $stayId, $total, $today, $by): HotelStay {
            // The orders first and then the business, in the order a normal payment locks them
            $orders = Order::where('business_id', $business->id)->whereIn('id', $orderIds)->orderBy('id')->lockForUpdate()->get();
            if ($orders->count() !== count(array_unique($orderIds))) {
                $this->fail('order', 'Some orders on this bill were not found.');
            }
            Business::whereKey($business->id)->lockForUpdate()->first();
            $stay = $this->guestIn($business, $stayId);
            $orders->each(fn (Order $o) => $this->orders->assertCanPay($o, Order::PAID_TO_ROOM));
            if (abs(round((float) $orders->sum('total'), 2) - $total) >= 0.01) {
                $this->fail('total', 'The bill was changed while this window was open. Close it and try again.');
            }

            foreach ($orders as $order) {
                $bill = $stay->booking->restaurantBills()->create([
                    'restaurant_order_id' => $order->id,
                    'order_number'        => $order->order_number,
                    'amount'              => $order->total,
                    'food_cost'           => $this->orders->closeToRoom($order),
                    'room_name'           => $stay->room_name,
                    'user_name'           => $by,
                    'charged_on'          => $today,
                    'charged_at'          => now(),
                ]);
                $stay->booking->billEvents()->create(['text' => "Added {$bill->title()}: ".number_format((float) $bill->amount, 2), 'user_name' => $by]);
            }

            return $stay;
        });
    }

    /** Charged to the wrong room: the order can be paid or charged again. Call inside HotelBillService::locked(). */
    public function takeOff(HotelRestaurantBill $bill): void
    {
        $order = Order::whereKey($bill->restaurant_order_id)->lockForUpdate()->first();
        if ($order?->status === Order::STATUS_PAID && $order->payment_method === Order::PAID_TO_ROOM) {
            $this->orders->reopenFromRoom($order, $bill->charged_at);
        }
        $bill->delete();
    }

    /**
     * The restaurant part of a bill, with the dishes of each order.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function details(HotelBooking $booking): Collection
    {
        return $booking->restaurantBills->load('order.items', 'order.table')->sortBy('id')->map(fn (HotelRestaurantBill $b) => [
            'id'           => (int) $b->id,
            'name'         => $b->title(),
            'order_number' => $b->order_number,
            'amount'       => (float) $b->amount,
            'room_name'    => $b->room_name,
            'charged_on'   => $b->charged_on->format('Y-m-d'),
            'charged_at'   => $b->charged_at?->toIso8601String(),
            'by'           => $b->user_name,
            'table'        => $b->order?->table?->name,
            'dishes'       => $b->order ? $b->order->items->whereNull('combo_parent_id')->where('status', '!=', 'cancelled')->sortBy('id')
                ->map(fn ($i) => ['name' => $i->displayName(), 'quantity' => (int) $i->quantity, 'total' => $i->lineTotal()])->values() : [],
            'discount'     => (float) ($b->order?->discount_amount ?? 0),
            'charges'      => $b->order ? array_map(fn (array $l) => ['name' => $l[0], 'amount' => $l[1]], $this->orders->chargeLines($b->order)) : [],
        ])->values();
    }

    private function inHouse(Business $business)
    {
        return HotelStay::with('booking.customer')->whereNull('left_on')
            ->whereHas('booking', fn ($q) => $q->where('business_id', $business->id)->where('status', 'checked_in'));
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
