<?php

namespace Modules\Hotel\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelGuestRequest;
use Modules\Hotel\Models\HotelStay;
use Modules\Restaurant\Models\Menu;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Services\MenuComboService;
use Modules\Restaurant\Services\MenuDesignService;
use Modules\Restaurant\Services\MenuOptionService;
use Modules\Restaurant\Services\MenuSetService;
use Modules\Restaurant\Services\OrderService;
use Modules\Restaurant\Services\OutsourceStockService;
use Modules\Restaurant\Services\RestaurantSettingsService;

/**
 * Food that a guest orders on the guest page. It is a guest request of the kind "food" until the staff
 * accept it. Only then it becomes a normal Room Service order, and the kitchen sees it.
 */
class HotelFoodOrderService
{
    /** Orders of one guest that nobody has answered yet. */
    public const WAITING_MAX = 3;

    public const QUANTITY_MAX = 20;

    /** The same order again within this time is the guest tapping twice, or a lost answer. */
    private const SAME_SECONDS = 120;

    public function __construct(
        private readonly OrderService $orders,
        private readonly MenuSetService $menus,
        private readonly MenuDesignService $clock,
        private readonly MenuOptionService $options,
        private readonly MenuComboService $combos,
        private readonly OutsourceStockService $outsourced,
        private readonly RestaurantSettingsService $restaurant,
        private readonly HotelBillPdfService $pdf,
    ) {}

    /** Only a plan with the restaurant has dishes to order. */
    public function available(Business $business): bool
    {
        return in_array('restaurant', $business->effectiveFeatureKeys(), true);
    }

    // ── The guest ───────────────────────────────────────────────────────────

    /** What can be ordered right now. @return array<string, mixed> */
    public function menu(Business $business, ?string $timezone): array
    {
        [$offers, $next] = $this->offers($business, $timezone);
        (new EloquentCollection($offers->pluck('item')->all()))->loadMissing(['categories', 'imageFile']);
        $groups = [];
        foreach ($offers as $offer) {
            $category = $offer['item']->categories->first();
            $groups[(int) ($category?->id ?? 0)] ??= ['name' => $category?->name ?? 'More', 'items' => []];
            $groups[(int) ($category?->id ?? 0)]['items'][] = $this->dish($offer);
        }
        if (isset($groups[0])) { // dishes without a category go last
            $rest = $groups[0];
            unset($groups[0]);
            $groups[] = $rest;
        }
        $charges = $this->restaurant->snapshotFor($business, Order::ROOM_SERVICE);

        return [
            'groups'  => array_values($groups),
            'next'    => $next,
            'extra'   => $charges['service_charge_percent'] > 0 || $charges['tax_lines'] !== [],
            'money'   => $this->pdf->moneyParts($business),
            'most'    => self::QUANTITY_MAX,
        ];
    }

    /**
     * Save the order of a guest. Prices come from the menu, never from the phone.
     *
     * @param list<array{id: int, quantity: int, option_ids?: list<string>, combo_picks?: list<array{group_id: string, menu_item_id: int}>}> $lines
     */
    public function place(Business $business, HotelStay $stay, array $lines, ?string $note, ?string $timezone): void
    {
        [$offers, , $dishes] = $this->offers($business, $timezone);
        $food = [];
        $wanted = [];
        $total = 0.0;
        foreach ($lines as $line) {
            $offer = $offers->get($line['id']) ?? $this->gone($business, $line['id']);
            $row = $this->line($offer, $line, $dishes);
            $total += $row['price'] * $row['quantity'];
            foreach ([$line['id'], ...array_column($row['combo_picks'], 'menu_item_id')] as $id) {
                $wanted[$id] = ($wanted[$id] ?? 0) + $row['quantity'];
            }
            $food[] = $row;
        }
        foreach ($wanted as $id => $quantity) {
            $left = $this->left($dishes->get($id) ?? $offers->get($id)['item']);
            if ($left !== null && $quantity > $left) {
                $name = ($dishes->get($id) ?? $offers->get($id)['item'])->name;
                $this->fail('items', "Only $left x $name left. Please order less of it.");
            }
        }

        DB::transaction(function () use ($business, $stay, $food, $note, $total): void {
            Business::whereKey($business->id)->lockForUpdate()->first();
            $stay = HotelStay::with('booking')->findOrFail($stay->id);
            if ($stay->left_on || $stay->booking->status !== 'checked_in') {
                $this->fail('items', 'Your stay has ended. Please call reception.');
            }
            $waiting = HotelGuestRequest::where('stay_id', $stay->id)->where('kind', HotelGuestRequest::FOOD)->fromRoomAndNew()->get();
            if ($waiting->contains(fn (HotelGuestRequest $r) => $r->food == $food && $r->note === $note && $r->created_at->gt(now()->subSeconds(self::SAME_SECONDS)))) {
                return; // it is here already
            }
            if ($waiting->count() >= self::WAITING_MAX) {
                $this->fail('items', 'Please wait until your last orders are accepted, or call reception.');
            }
            HotelGuestRequest::create([
                'business_id' => $business->id, 'booking_id' => $stay->booking_id, 'stay_id' => $stay->id, 'room_name' => $stay->room_name,
                'name' => 'Food order', 'kind' => HotelGuestRequest::FOOD, 'price' => round($total, 2), 'quantity' => 1, 'note' => $note, 'status' => 'waiting',
                'asked_by' => 'Guest', 'from_guest' => true, 'food' => $food,
            ]);
        });
    }

    /**
     * How far the orders of a guest are: the step in the kitchen, and the real total.
     *
     * @param Collection<int, HotelGuestRequest> $requests
     * @return array<int, array{status: string, total: float}> by request id
     */
    public function progress(Collection $requests): array
    {
        $food = $requests->where('kind', HotelGuestRequest::FOOD);
        $ids = $food->pluck('restaurant_order_id')->filter()->all();
        $orders = $ids ? Order::whereIn('id', $ids)->get(['id', 'status', 'total'])->keyBy('id') : collect();

        return $food->mapWithKeys(function (HotelGuestRequest $r) use ($orders): array {
            $order = $orders->get($r->restaurant_order_id);
            $status = $r->status === 'waiting' ? 'sent' : match ($order?->status) {
                Order::STATUS_PENDING   => 'accepted',
                Order::STATUS_PREPARING => 'preparing',
                Order::STATUS_READY     => 'ready',
                Order::STATUS_SERVED, Order::STATUS_PAID => 'done',
                default => 'declined', // not accepted, or cancelled or deleted in the restaurant
            };

            return [$r->id => ['status' => $status, 'total' => (float) ($order?->total ?? $r->price)]];
        })->all();
    }

    // ── The staff ───────────────────────────────────────────────────────────

    /** Orders that wait for an answer, the oldest first. @return Collection<int, HotelGuestRequest> */
    public function waiting(Business $business): Collection
    {
        return $this->query($business)->with(['booking.customer', 'stay'])->fromRoomAndNew()->orderBy('id')->limit(100)->get();
    }

    /** @return array<string, mixed> */
    public function format(HotelGuestRequest $r): array
    {
        return [
            'id'        => (int) $r->id,
            'room_name' => $r->roomName(),
            'guest'     => (string) ($r->booking->customer?->name ?? $r->booking->guest_name),
            'items'     => $this->lines($r),
            'note'      => $r->note,
            'total'     => (float) $r->price,
            'sold_out'  => $this->soldOut($r),
            'asked_at'  => $r->created_at?->toIso8601String(),
        ];
    }

    /** The dishes in words. @return list<array{quantity: int, name: string, options: string, amount: float}> */
    public function lines(HotelGuestRequest $r): array
    {
        return array_map(fn (array $l) => [
            'quantity' => (int) $l['quantity'], 'name' => $l['name'], 'options' => $l['options'], 'amount' => round($l['price'] * $l['quantity'], 2),
        ], $r->food ?? []);
    }

    /** From now on it is a Room Service order like any other: it goes to the kitchen. */
    public function accept(Business $business, int $id, ?string $by): Order
    {
        return DB::transaction(function () use ($business, $id, $by): Order {
            $request = $this->toAnswer($business, $id);
            if (! $request->stay || $request->stay->left_on) {
                $this->fail('request', 'This guest is not in the room any more. Decline this order.');
            }
            $this->ensureOnMenu($business, $request);
            $order = $this->orders->create($business, [
                'order_type' => Order::ROOM_SERVICE,
                'stay_id'    => $request->stay_id,
                'notes'      => $request->note,
                'items'      => array_map(fn (array $l) => [
                    'menu_item_id' => $l['menu_item_id'], 'name' => $l['name'], 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'],
                    'option_ids' => $l['option_ids'], 'combo_picks' => $l['combo_picks'],
                ] + ($l['menu_id'] ? ['menu_id' => $l['menu_id']] : []), $request->food),
            ]);
            $this->close($request, 'done', $by, ['accepted_at' => now(), 'accepted_by' => $by, 'restaurant_order_id' => $order->id]);

            return $order->load('items');
        });
    }

    public function decline(Business $business, int $id, ?string $by): void
    {
        DB::transaction(fn () => $this->close($this->toAnswer($business, $id), 'cancelled', $by));
    }

    /** What the kitchen ticket needs (electron_app/renderer/js/kitchen-print.js). @return array<string, mixed> */
    public function ticket(Order $order): array
    {
        $line = fn (OrderItem $i) => [
            'menu_item_id' => $i->menu_item_id, 'name' => $i->name, 'quantity' => (int) $i->quantity, 'no_kitchen' => (bool) $i->no_kitchen,
            'options_label' => $i->optionsLabel(), 'notes' => $i->notes, 'status' => $i->status,
        ];
        $parts = $order->items->whereNotNull('combo_parent_id')->groupBy('combo_parent_id');

        return [
            'id' => (int) $order->id, 'order_number' => $order->order_number, 'order_type' => $order->order_type,
            'room_name' => $order->room_name, 'customer_name' => $order->customer_name, 'notes' => $order->notes,
            'items' => $order->items->whereNull('combo_parent_id')->sortBy('id')
                ->map(fn (OrderItem $i) => $line($i) + ['combo_items' => $parts->get($i->id)?->map($line)->values()->all()])->values()->all(),
        ];
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /**
     * The dishes on sale for room service now, by the same rules as the till (js/restaurant-menus.js): the menus
     * that run now, or every dish when no menu is made for room service.
     *
     * @return array{Collection<int, array{item: MenuItem, menu_id: ?int, price: float, combo: list<array>}>, list<string>, Collection<int, MenuItem>}
     *         the offers by dish, when the menus start if none runs now, and every dish that is not sold out
     */
    private function offers(Business $business, ?string $timezone): array
    {
        $this->outsourced->levels($business); // expired food out of stock first
        $dishes = MenuItem::where('business_id', $business->id)->where('is_available', true)->orderBy('sort_order')->orderBy('name')->get()
            ->reject(fn (MenuItem $m) => $m->isSoldOut() || $this->left($m) === 0)->keyBy('id');
        $menus = $this->menus->forBusiness($business)->filter(fn (Menu $m) => $m->is_active && in_array(Order::ROOM_SERVICE, $m->order_types ?? [], true));
        $next = [];
        if ($menus->isEmpty()) {
            $rows = $dishes->map(fn (MenuItem $m) => ['item' => $m, 'menu_id' => null, 'price' => (float) $m->price]);
        } else {
            $now = $this->clock->now($business, $timezone);
            $running = $menus->filter(fn (Menu $m) => MenuDesignService::isRunning($m, $now));
            $rows = collect();
            foreach ($running as $menu) {
                foreach ($menu->items as $entry) {
                    if ($dishes->has($entry->id) && ! $rows->has($entry->id)) { // on two menus: the first one sets the price
                        $rows->put($entry->id, ['item' => $dishes[$entry->id], 'menu_id' => (int) $menu->id, 'price' => (float) ($entry->pivot->price ?? $entry->price)]);
                    }
                }
            }
            $next = $running->isEmpty() ? $menus->map(fn (Menu $m) => "{$m->name}: ".MenuDesignService::whenText($m))->values()->all() : [];
        }

        $offers = $rows->map(fn (array $o) => $o + ['combo' => $this->comboGroups($o['item'], $dishes)])
            // The till cannot sell a dish without a price; a combo needs a dish in every group
            ->filter(fn (array $o) => $o['price'] > 0 && (! $o['item']->isCombo() || count($o['combo']) === count($o['item']->combo_groups)));

        return [$offers, $next, $dishes];
    }

    /** @return list<array{id: string, name: string, choices: list<array{menu_item_id: int, name: string, price: float}>}> only what is not sold out */
    private function comboGroups(MenuItem $item, Collection $dishes): array
    {
        return $item->isCombo() ? $this->combos->forTill($item, $dishes) : [];
    }

    /** What is left of a dish that is bought ready made. Null: it is not counted. */
    private function left(MenuItem $item): ?int
    {
        return $item->tracksOutsourcedStock() && ! $item->outsource_oversell ? max(0, (int) floor((float) $item->outsource_stock)) : null;
    }

    /** One dish for the phone. @return array<string, mixed> */
    private function dish(array $offer): array
    {
        $item = $offer['item'];

        return [
            'id'      => (int) $item->id,
            'name'    => $item->name,
            'text'    => trim((string) $item->description) ?: null,
            'price'   => $offer['price'],
            'image'   => $item->imageFile?->publicUrl(),
            'left'    => $this->left($item),
            'options' => $item->isCombo() ? [] : array_values(array_map(fn (array $g) => [
                'id' => (string) $g['id'], 'name' => $g['name'], 'min' => (int) ($g['min'] ?? 0), 'max' => (int) ($g['max'] ?? 0),
                'options' => array_values(array_map(fn (array $o) => ['id' => (string) $o['id'], 'name' => $o['name'], 'price' => (float) $o['price']], $g['options'] ?? [])),
            ], $item->option_groups ?? [])),
            'combo'   => $offer['combo'],
        ];
    }

    /** Check one line and work out its price. @return array<string, mixed> as saved in the food column */
    private function line(array $offer, array $line, Collection $dishes): array
    {
        $item = $offer['item'];
        $optionIds = $item->isCombo() ? [] : array_values($line['option_ids'] ?? []);
        $picks = $item->isCombo() ? array_values($line['combo_picks'] ?? []) : [];
        if ($item->isCombo()) {
            $picked = $this->combos->resolve($item, $picks);
            foreach ($picked['dishes'] as $d) {
                if (! $dishes->has($d['menu_item']->id)) {
                    $this->fail('items', "{$d['menu_item']->name} is sold out now. Choose another one for {$item->name}.");
                }
            }
            $names = array_map(fn (array $d) => $d['menu_item']->name, $picked['dishes']);
        } else {
            $picked = $this->options->resolve($item, $optionIds);
            $names = array_column($picked['lines'], 'name');
        }

        return [
            'menu_item_id' => (int) $item->id, 'menu_id' => $offer['menu_id'], 'name' => $item->name, 'quantity' => (int) $line['quantity'],
            'unit_price' => $offer['price'], 'price' => max(0.0, round($offer['price'] + $picked['delta'], 2)),
            'option_ids' => $optionIds, 'combo_picks' => $picks, 'options' => implode(', ', $names),
        ];
    }

    private function gone(Business $business, int $id): never
    {
        $name = MenuItem::where('business_id', $business->id)->whereKey($id)->value('name') ?? 'One of the dishes';
        $this->fail('items', "$name is not available now. Take it off your order.");
    }

    /** Sold out after the guest sent the order: the staff decide. @return list<string> */
    private function soldOut(HotelGuestRequest $r): array
    {
        $items = MenuItem::where('business_id', $r->business_id)->whereIn('id', $this->dishIds($r))->get();

        return $items->filter(fn (MenuItem $m) => ! $m->is_available || $m->isSoldOut() || $this->left($m) === 0)->pluck('name')->values()->all();
    }

    private function ensureOnMenu(Business $business, HotelGuestRequest $r): void
    {
        $found = MenuItem::where('business_id', $business->id)->whereIn('id', $this->dishIds($r))->pluck('id')->all();
        foreach ($r->food ?? [] as $line) {
            if (array_diff([$line['menu_item_id'], ...array_column($line['combo_picks'], 'menu_item_id')], $found)) {
                $this->fail('request', "{$line['name']} was deleted from the menu. Decline this order and call the guest.");
            }
        }
    }

    /** @return list<int> */
    private function dishIds(HotelGuestRequest $r): array
    {
        return collect($r->food ?? [])->flatMap(fn (array $l) => [$l['menu_item_id'], ...array_column($l['combo_picks'], 'menu_item_id')])->unique()->values()->all();
    }

    private function query(Business $business): Builder
    {
        return HotelGuestRequest::where('business_id', $business->id)->where('kind', HotelGuestRequest::FOOD);
    }

    /** Two people can click at the same time: only the first one counts. Call inside a transaction. */
    private function toAnswer(Business $business, int $id): HotelGuestRequest
    {
        Business::whereKey($business->id)->lockForUpdate()->first();
        $request = $this->query($business)->with('stay')->findOrFail($id);
        if ($request->status !== 'waiting') {
            $this->fail('request', $request->status === 'cancelled' ? 'This order was declined already.' : 'This order was accepted already.');
        }

        return $request;
    }

    private function close(HotelGuestRequest $request, string $status, ?string $by, array $more = []): void
    {
        $room = $request->roomName(); // before the status changes
        $request->update($more + ['status' => $status, 'room_name' => $room, 'closed_at' => now(), 'closed_by' => $by]);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
