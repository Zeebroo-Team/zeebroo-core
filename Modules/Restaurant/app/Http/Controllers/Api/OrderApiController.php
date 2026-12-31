<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesOfflineTime;
use Modules\Restaurant\Http\Controllers\Concerns\PagesLists;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Models\RestaurantTable;
use Modules\Restaurant\Services\BillSplitService;
use Modules\Restaurant\Services\DeliveryServiceCatalog;
use Modules\Restaurant\Services\KitchenDisplayService;
use Modules\Restaurant\Services\MenuService;
use Modules\Restaurant\Services\MenuSetService;
use Modules\Restaurant\Services\OrderService;
use Modules\Restaurant\Services\OutsourceStockService;
use Modules\Restaurant\Services\RestaurantSettingsService;
use Modules\Restaurant\Services\TableMoveService;
use Modules\Restaurant\Services\BillDiscountService;
use Modules\Restaurant\Services\StationStatusService;
use Modules\Restaurant\Services\MenuComboService;
use Illuminate\Support\Collection;

class OrderApiController extends Controller
{
    use PagesLists, ResolvesOfflineTime, ResolvesRestaurantBusiness;

    public function __construct(
        private readonly OrderService $orders,
        private readonly MenuService  $menu,
        private readonly RestaurantSettingsService $settings,
        private readonly BillSplitService $split,
        private readonly KitchenDisplayService $kitchen,
        private readonly MenuSetService $menus,
        private readonly StationStatusService $stations,
        private readonly MenuComboService $combos,
        private readonly DeliveryServiceCatalog $delivery,
        private readonly OutsourceStockService $outsourced,
    ) {}

    private function resolveBusiness(Request $request): Business|JsonResponse
    {
        $b = $this->requireBusiness($request);
        return $b instanceof Business ? $b : response()->json(['error' => 'Business not found'], 404);
    }

    public function bootstrap(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $tables = RestaurantTable::where('business_id', $business->id)
            ->where('status', '!=', 'inactive')
            ->orderBy('name')
            ->get()
            ->map(fn ($t) => [
                'id'       => (int) $t->id,
                'name'     => $t->name,
                'capacity' => $t->capacity,
                'status'   => $t->status,
            ]);

        $this->outsourced->levels($business); // expired food out of stock first

        // Combos name their dishes for the till
        $dishes     = MenuItem::where('business_id', $business->id)->get(['id', 'name', 'business_id'])->keyBy('id');
        $formatItem = fn (MenuItem $m) => [
            'id'        => (int) $m->id,
            'name'      => $m->name,
            'price'     => (float) $m->price,
            // Optional: wholesale, and prices of its own per delivery service
            'wholesale_price' => $m->wholesale_price === null ? null : (float) $m->wholesale_price,
            'service_prices'  => (object) ($m->service_prices ?? []),
            'image_url' => $m->imageFile?->publicUrl(),
            // Bought ready made: what is left (null = not counted), and whether the kitchen gets it
            'outsourced' => $m->is_outsourced && ! $m->isCombo() ? [
                'stock'    => $m->tracksOutsourcedStock() ? (float) $m->outsource_stock : null,
                'oversell' => (bool) $m->outsource_oversell,
                'kitchen'  => ! $m->skipsKitchen(),
            ] : null,
            // Option groups for the POS picker ("Size: pick 1", "Extras"). A combo has none.
            'option_groups' => $m->isCombo() ? [] : ($m->option_groups ?? []),
            // Combo: one dish from each group, e.g. Main: Kottu or Fried Rice
            'combo_groups'  => $m->isCombo() ? $this->combos->forTill($m, $dishes) : [],
        ];

        $categories = $this->menu->categoriesForBusiness($business)
            ->load('menuItems.imageFile')
            ->map(fn ($c) => [
                'id'    => (int) $c->id,
                'name'  => $c->name,
                'items' => $c->menuItems->filter(fn ($m) => $m->is_available)->values()->map($formatItem),
            ]);

        $menus = $this->menus->forBusiness($business);
        // Dishes without a category can be on a menu too.
        $loose = $menus->isEmpty() ? collect() : MenuItem::where('business_id', $business->id)
            ->whereNull('menu_category_id')
            ->where('is_available', true)
            ->with('imageFile')
            ->get()
            ->map($formatItem);

        return response()->json([
            'data' => [
                'tables'     => $tables->values(),
                'categories' => $categories->values(),
                // Breakfast, Lunch, Delivery: the POS works out which one runs now, on its own clock.
                'menus'       => $menus->map(fn ($m) => MenuApiController::format($m))->values(),
                'loose_items' => $loose->values(),
                'currency'   => (string) (get_settings('business.currency', '', $business) ?: ''),
                // Own Delivery, Uber Eats...: the switched-off ones too, marked
                'delivery_services' => $this->delivery->all($business),
                // For the POS to preview the bill; the server works out the real one.
                'charges'    => [
                    'service_charge' => $this->settings->get($business)['service_charge'],
                    'tax_lines'      => $this->settings->snapshotFor($business, 'dine_in')['tax_lines'],
                ],
                // Kitchen stations, for splitting kitchen tickets by printer.
                'stations'   => $this->settings->stations($business),
                // Customer copy (order number slip) at Send to Kitchen: ask / always / never.
                // bill_print: pos (follow Settings - Printer) / preview / print straight away.
                'receipt'    => [
                    'customer_copy' => $this->settings->customerCopy($business),
                    'bill_print'    => $this->settings->billPrint($business),
                    // Kitchen tickets: print straight away / preview first.
                    'kitchen_print' => $this->settings->kitchenPrint($business),
                ],
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $status = (string) $request->query('status', 'all');
        $search = (string) $request->query('q', '');

        $query = Order::where('business_id', $business->id)->with(['table', 'items', 'payments']);

        if ($status === 'open') {
            // Still with the kitchen.
            $query->whereNotIn('status', ['served', 'paid', 'cancelled']);
        } elseif ($status === 'unpaid') {
            // Still on the table's bill, served included.
            $query->whereNotIn('status', OrderService::CLOSED_STATUSES);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        // One type, or several: type=takeaway,delivery,room_service
        $types = array_intersect(explode(',', (string) $request->query('type', 'all')), RestaurantSettingsService::ORDER_TYPES);
        if ($types !== []) {
            $query->whereIn('order_type', $types);
        }

        if ($tableId = $request->query('table_id')) {
            $query->where('table_id', (int) $tableId);
        }

        // One takeaway or delivery bill: its first order and any follow-up orders.
        if ($billId = (int) $request->query('bill')) {
            $query->onBill($billId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                  ->orWhere('customer_name', 'like', "%{$search}%")
                  ->orWhere('room_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%")
                  ->orWhere('delivery_address', 'like', "%{$search}%");
            });
        }

        $query->latest()->latest('id');
        if ($status === 'open' && $request->boolean('stations')) {
            // The kitchen screens: every open order at once, or the oldest tickets would be missing.
            $paginated = $query->paginate(max(1, (clone $query)->count()), ['*'], 'page', 1);
        } else {
            $perPage   = min(100, max(1, (int) $request->query('per_page', 25)));
            $paginated = $query->paginate($perPage);
            if ($request->has('per_page') && $paginated->isEmpty() && $paginated->currentPage() > 1) {
                $paginated = $query->paginate($perPage, ['*'], 'page', $paginated->lastPage());
            }
        }

        $statusCounts = Order::where('business_id', $business->id)
            ->selectRaw('status, count(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->toArray();

        $orders = $paginated->map(fn ($o) => $this->formatOrder($o))->values()->all();
        if ($request->boolean('stations')) {
            $orders = $this->withStations($business, $orders);
        }

        return response()->json([
            'data'          => $orders,
            'meta'          => $this->pageMeta($paginated),
            'status_counts' => $statusCounts,
            'currency'      => (string) (get_settings('business.currency', '', $business) ?: ''),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $data = $request->validate([
            'order_type'           => ['required', Rule::in(RestaurantSettingsService::ORDER_TYPES)],
            // Room service: the guest's stay, from GET /restaurant/rooms
            'stay_id'              => ['required_if:order_type,' . Order::ROOM_SERVICE, 'nullable', 'integer'],
            'table_id'             => ['nullable', 'integer', Rule::exists('restaurant_tables', 'id')->where('business_id', $business->id)],
            // A follow-up order on an open takeaway or delivery bill
            'bill_order_id'        => ['nullable', 'integer', Rule::exists('restaurant_orders', 'id')->where('business_id', $business->id)],
            'customer_name'        => ['nullable', 'string', 'max:255'],
            'customer_phone'       => ['nullable', 'string', 'max:30'],
            'delivery_service'     => ['nullable', 'string', 'max:36'],
            'delivery_service_name'=> ['nullable', 'string', 'max:60'],
            'delivery_ref'         => ['nullable', 'string', 'max:60'],
            'price_type'           => ['nullable', 'in:retail,wholesale'],
            'delivery_address'     => ['nullable', 'string', 'max:1000'],
            'delivery_fee'         => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rider_name'           => ['nullable', 'string', 'max:255'],
            'service_charge_waived'=> ['nullable', 'boolean'],
            'notes'                => ['nullable', 'string', 'max:1000'],
            'items'                => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['nullable', 'integer'],
            'items.*.menu_id'      => ['nullable', 'integer'],
            'items.*.product_id'   => ['nullable', 'integer'],
            'items.*.name'         => ['required', 'string', 'max:255'],
            'items.*.quantity'     => ['required', 'integer', 'min:1'],
            'items.*.unit_price'   => ['required', 'numeric', 'min:0'],
            'items.*.notes'        => ['nullable', 'string', 'max:500'],
            'items.*.option_ids'   => ['sometimes', 'array', 'max:60'],
            'items.*.option_ids.*' => ['string', 'max:36'],
            'items.*.combo_picks'                => ['sometimes', 'array', 'max:' . MenuComboService::MAX_GROUPS],
            'items.*.combo_picks.*.group_id'     => ['required', 'string', 'max:36'],
            'items.*.combo_picks.*.menu_item_id' => ['required', 'integer'],
            // A discount picked before the first send (the order may have been queued offline)
            'discount'             => ['nullable', 'array'],
            'discount.type'        => ['nullable', Rule::in([BillDiscountService::PERCENT, BillDiscountService::AMOUNT])],
            'discount.value'       => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'discount.reason'      => ['nullable', 'string', 'max:255'],
        ], ['stay_id.required_if' => 'Choose a room.']);

        // Never refuse the order for its discount: the kitchen may already be cooking it.
        // Without the permission, or without a reason, it is sent without one.
        $d = $data['discount'] ?? [];
        $member = $this->resolveMember($request, $business);
        unset($data['discount']);
        if (! empty($d['type']) && (float) ($d['value'] ?? 0) > 0 && trim((string) ($d['reason'] ?? '')) !== ''
            && ($member === null || $member->hasPermission('rst_discount'))) {
            $data['discount']    = ['type' => $d['type'], 'value' => (float) $d['value'], 'reason' => mb_substr(trim($d['reason']), 0, 255)];
            $data['discount_by'] = $request->user();
        }

        $order = $this->orders->create($business, $data);
        $order->load(['table', 'items']);

        return response()->json(['data' => $this->formatOrder($order)], 201);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $order->load(['table', 'items']);

        return response()->json(['data' => $this->formatOrder($order)]);
    }

    public function transition(Request $request, Order $order): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'status'    => ['required', 'string'],
            // Cancelling only: was the food already made (waste) or not (stays in stock)?
            'food_made' => ['nullable', 'boolean'],
        ]);
        $newStatus = $data['status'];

        // The kitchen may move an order along, but not cancel it or call it paid.
        if ($newStatus === Order::STATUS_CANCELLED) {
            $this->abortUnlessPerm($request, $business, 'rst_orders');
        } elseif ($newStatus === Order::STATUS_PAID) {
            $this->abortUnlessPerm($request, $business, 'rst_pos');
        }

        if (! $this->orders->transitionStatus($order, $newStatus, isset($data['food_made']) ? (bool) $data['food_made'] : null)) {
            return response()->json(['error' => "Cannot transition from {$order->status} to {$newStatus}"], 422);
        }

        $order->refresh()->load(['table', 'items']);

        return response()->json(['data' => $this->formatOrder($order)]);
    }

    /** A kitchen station (Grill, Bar) moves its own dishes on; the order follows. */
    public function stationStatus(Request $request, Order $order): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'station_id' => ['required', 'string', 'max:64'],
            'status'     => ['required', 'in:preparing,ready,served'],
        ]);

        if (! $this->stations->set($business, $order, $data['station_id'], $data['status'])) {
            return response()->json(['error' => 'This order was changed on another screen.'], 422);
        }

        $order->refresh()->load(['table', 'items']);

        return response()->json(['data' => $this->withStations($business, [$this->formatOrder($order)])[0]]);
    }

    public function updateDelivery(Request $request, Order $order): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'delivery_address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'delivery_fee'     => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'rider_name'       => ['sometimes', 'nullable', 'string', 'max:255'],
            'delivery_ref'     => ['sometimes', 'nullable', 'string', 'max:60'],
            'customer_name'    => ['sometimes', 'nullable', 'string', 'max:255'],
            'customer_phone'   => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        $order = $this->orders->updateDelivery($order, $data)->load(['table', 'items']);

        return response()->json(['data' => $this->formatOrder($order)]);
    }

    public function updateCharges(Request $request, Order $order): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate(['service_charge_waived' => ['required', 'boolean']]);

        $order = $this->orders->setServiceChargeWaived($order, (bool) $data['service_charge_waived'])->load(['table', 'items']);

        return response()->json(['data' => $this->formatOrder($order)]);
    }

    /** Give the whole unpaid bill a discount, change it, or take it off (type null). */
    public function discount(Request $request, BillDiscountService $discounts): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $data = $request->validate([
            'order_ids'   => ['required', 'array', 'min:1', 'max:100'],
            'order_ids.*' => ['integer'],
            'type'        => ['nullable', Rule::in([BillDiscountService::PERCENT, BillDiscountService::AMOUNT])],
            'value'       => ['required_with:type', 'nullable', 'numeric', 'min:0.01', 'max:99999999'],
            'reason'      => ['required_with:type', 'nullable', 'string', 'max:255'],
        ], ['reason.required_with' => 'Choose a reason for the discount.', 'value.required_with' => 'Enter the discount.']);

        $orders = $discounts->apply($business, $data['order_ids'], empty($data['type']) ? null : [
            'type' => $data['type'], 'value' => (float) $data['value'], 'reason' => (string) $data['reason'],
        ], $request->user())->load(['table', 'items']);

        return response()->json(['data' => $orders->map(fn (Order $o) => $this->formatOrder($o))->values()->all()]);
    }

    /** Move the open orders of a table to a free one, or merge them with another table's bill. */
    public function moveTable(Request $request, RestaurantTable $restaurantTable, TableMoveService $mover): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $restaurantTable->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'to_table_id' => ['required', 'integer', Rule::exists('restaurant_tables', 'id')->where('business_id', $business->id)],
            'merge'       => ['required', 'boolean'],
        ]);
        $to     = RestaurantTable::findOrFail($data['to_table_id']);
        $orders = $mover->move($restaurantTable, $to, (bool) $data['merge'])->load(['table', 'items']);

        return response()->json(['data' => [
            'from'   => ['id' => (int) $restaurantTable->id, 'name' => $restaurantTable->name, 'status' => $restaurantTable->fresh()->status],
            'to'     => ['id' => (int) $to->id, 'name' => $to->name, 'status' => $to->fresh()->status],
            'orders' => $orders->map(fn (Order $o) => $this->formatOrder($o))->values()->all(),
        ]]);
    }

    public function itemStatuses(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $ids = array_filter(array_map('intval', (array) $request->query('ids', [])));
        if (empty($ids)) return response()->json([]);

        $statuses = OrderItem::whereIn('id', $ids)
            ->whereHas('order', fn ($q) => $q->where('business_id', $business->id))
            ->pluck('status', 'id');

        return response()->json($statuses);
    }

    public function addItems(Request $request, Order $order): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'items'                => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['nullable', 'integer'],
            'items.*.menu_id'      => ['nullable', 'integer'],
            // An Inventory product sold with the food (a bottle of soda)
            'items.*.product_id'   => ['nullable', 'integer'],
            'items.*.name'         => ['required', 'string', 'max:255'],
            'items.*.quantity'     => ['required', 'integer', 'min:1'],
            'items.*.unit_price'   => ['required', 'numeric', 'min:0'],
            'items.*.notes'        => ['nullable', 'string', 'max:500'],
            'items.*.option_ids'   => ['sometimes', 'array', 'max:60'],
            'items.*.option_ids.*' => ['string', 'max:36'],
            'items.*.combo_picks'                => ['sometimes', 'array', 'max:' . MenuComboService::MAX_GROUPS],
            'items.*.combo_picks.*.group_id'     => ['required', 'string', 'max:36'],
            'items.*.combo_picks.*.menu_item_id' => ['required', 'integer'],
        ]);

        $newItems = DB::transaction(fn () => array_map(
            fn (array $line) => $this->orders->addItem($order, $line),
            $data['items'],
        ));

        return response()->json([
            'data' => [
                'items' => $this->formatItems($order->items()->get(), [], array_map(fn (OrderItem $i) => (int) $i->id, $newItems)),
                // Another till may have moved the order to a new table
                'table' => $order->table ? ['id' => (int) $order->table->id, 'name' => $order->table->name] : null,
            ],
        ]);
    }

    public function updateItemStatus(Request $request, Order $order, OrderItem $item): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }
        if ((int) $item->order_id !== (int) $order->id) {
            return response()->json(['error' => 'Item not in this order'], 404);
        }

        $status = $request->validate([
            'status' => ['required', 'in:pending,preparing,ready,served'],
        ])['status'];

        $item->update(['status' => $status]);

        return response()->json(['success' => true, 'status' => $status]);
    }

    /** Take a dish, or some of its quantity, off an order the kitchen already has. */
    public function removeItem(Request $request, Order $order, OrderItem $item): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }
        if ((int) $item->order_id !== (int) $order->id) {
            return response()->json(['error' => 'Item not in this order'], 404);
        }

        $data = $request->validate([
            'quantity'  => ['required', 'integer', 'min:1'],
            // Both needed once the kitchen has started (OrderService checks)
            'reason'    => ['nullable', 'string', 'max:255'],
            'food_made' => ['nullable', 'boolean'],
        ]);

        $this->orders->removeItem($order, $item, [
            'quantity'       => (int) $data['quantity'],
            'reason'         => $data['reason'] ?? null,
            'food_made'      => isset($data['food_made']) ? (bool) $data['food_made'] : null,
            'by'             => $request->user(),
            'require_reason' => true,
        ]);

        // Cancelled when that was the last dish
        $order->refresh()->load(['table', 'items']);

        return response()->json(['data' => $this->formatOrder($order)]);
    }

    public function completeOrder(Request $request, Order $order): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'payment_method'    => ['required', 'string', 'in:cash,card,transfer,app'],
            'amount_tendered'   => ['nullable', 'numeric', 'min:0'],
            // Paid offline and uploaded later: when it really happened
            'occurred_at'       => ['nullable', 'date'],
        ]);

        $sale = $this->orders->complete(
            $order,
            $business,
            $request->user(),
            $data['payment_method'],
            isset($data['amount_tendered']) ? (float) $data['amount_tendered'] : null,
            paidAt: $this->offlineOccurredAt($request),
        );

        // The desktop prints the bill from this (receipt number, cashier, change).
        return response()->json([
            'success' => true,
            'data'    => [
                'sale' => [
                    'id'              => (int) $sale->id,
                    'sale_number'     => $sale->sale_number,
                    'total'           => round((float) $sale->total, 2),
                    'amount_tendered' => round((float) $sale->amount_tendered, 2),
                    'change_amount'   => round((float) $sale->change_amount, 2),
                    'sold_at'         => $sale->sold_at?->toIso8601String(),
                    'cashier'         => ['name' => (string) ($request->user()?->name ?? '')],
                ],
                'order_number' => $order->order_number,
            ],
        ]);
    }

    /**
     * Pay one part of a split bill (the unpaid orders of one tab): an even
     * share by amount, or chosen items. Each part is its own POS sale.
     */
    public function payPart(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $data = $request->validate([
            'order_ids'               => ['required', 'array', 'min:1', 'max:30'],
            'order_ids.*'             => ['integer'],
            'mode'                    => ['required', 'string', 'in:amount,items'],
            'amount'                  => ['required_if:mode,amount', 'nullable', 'numeric', 'min:0.01'],
            'label'                   => ['nullable', 'string', 'max:60'],
            'items'                   => ['required_if:mode,items', 'nullable', 'array', 'max:200'],
            'items.*.order_item_id'   => ['required', 'integer'],
            'items.*.quantity'        => ['required', 'integer', 'min:1'],
            'payment_method'          => ['required', 'string', 'in:cash,card,transfer,app'],
            'amount_tendered'         => ['nullable', 'numeric', 'min:0'],
        ]);

        $result = $this->split->payPart(
            $business,
            $request->user(),
            $data['order_ids'],
            ['mode' => $data['mode'], 'amount' => $data['amount'] ?? null, 'items' => $data['items'] ?? [], 'label' => $data['label'] ?? null],
            $data['payment_method'],
            isset($data['amount_tendered']) ? (float) $data['amount_tendered'] : null,
        );

        $orders = Order::where('business_id', $business->id)
            ->whereIn('id', $data['order_ids'])
            ->with(['table', 'items', 'payments'])
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => [
                'sale'             => [
                    'id'          => (int) $result['sale']->id,
                    'sale_number' => $result['sale']->sale_number,
                    'total'       => $result['amount'],
                    'cashier'     => ['name' => (string) ($request->user()?->name ?? '')],
                ],
                'amount'           => $result['amount'],
                'balance'          => $result['balance'],
                'closed_order_ids' => $result['closed_order_ids'],
                'orders'           => $orders->map(fn (Order $o) => $this->formatOrder($o))->values()->all(),
            ],
        ]);
    }

    public function clearOrder(Request $request, Order $order): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $order->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        // Cancels rather than deletes, so the order stays on record and stock goes back.
        $this->orders->cancel($order);

        return response()->json(['success' => true]);
    }

    /** Tags every item with the kitchen station that makes it (Kitchen Display). */
    private function withStations(Business $business, array $orders): array
    {
        $ids = [];
        foreach ($orders as $order) {
            foreach ($order['items'] as $item) {
                foreach ([$item, ...($item['combo_items'] ?? [])] as $one) {
                    if ($one['menu_item_id']) {
                        $ids[$one['menu_item_id']] = $one['menu_item_id'];
                    }
                }
            }
        }
        $map   = $this->kitchen->itemStations($business, array_values($ids));
        $first = $this->kitchen->firstStationId($business);

        foreach ($orders as &$order) {
            foreach ($order['items'] as &$item) {
                $item['station_id'] = $map[$item['menu_item_id'] ?? 0] ?? $first;
                foreach ($item['combo_items'] ?? [] as $k => $part) {
                    $item['combo_items'][$k]['station_id'] = $map[$part['menu_item_id'] ?? 0] ?? $first;
                }
            }
            unset($item);
        }

        return $orders;
    }

    private function formatOrder(Order $order): array
    {
        $order->loadMissing('payments');
        $paidQty = $order->paidQuantities();

        return [
            'id'             => (int) $order->id,
            'order_number'   => $order->order_number,
            // First order of the bill this one was added to; null = its own bill
            'bill_order_id'  => $order->bill_order_id ? (int) $order->bill_order_id : null,
            'order_type'     => $order->order_type,
            'type_label'     => $order->typeLabel(),
            'status'         => $order->status,
            'status_color'   => $order->statusColor(),
            'table'          => $order->table
                ? ['id' => (int) $order->table->id, 'name' => $order->table->name]
                : null,
            'stay_id'        => $order->hotel_stay_id,
            'room_name'      => $order->room_name,
            'customer_name'  => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'delivery_service' => $order->delivery_service,
            'delivery_service_name' => $order->delivery_service_name,
            'delivery_ref'   => $order->delivery_ref,
            'price_type'     => $order->price_type,
            'delivery_address' => $order->delivery_address,
            'rider_name'     => $order->rider_name,
            'notes'          => $order->notes,
            'subtotal'       => round((float) $order->subtotal, 2),
            'discount_amount'=> round((float) $order->discount_amount, 2),
            // How it was given: percent (value = the %) or amount (value = this order's share)
            'discount_type'  => $order->discount_type,
            'discount_value' => $order->discount_value === null ? null : round((float) $order->discount_value, 2),
            'discount_reason'=> $order->discount_reason,
            'discount_by'    => $order->discount_by_name,
            'discount_label' => (float) $order->discount_amount > 0 ? $this->orders->discountLabel($order) : null,
            'delivery_fee'   => round((float) $order->delivery_fee, 2),
            'service_charge_percent' => round((float) $order->service_charge_percent, 2),
            'service_charge_waived'  => (bool) $order->service_charge_waived,
            'service_charge' => round((float) $order->service_charge, 2),
            'tax_amount'     => round((float) $order->tax_amount, 2),
            // Ready-made bill lines (service charge, each tax, delivery fee).
            'charge_lines'   => array_map(
                fn (array $l) => ['label' => $l[0], 'amount' => $l[1]],
                $this->orders->chargeLines($order),
            ),
            'total'          => round((float) $order->total, 2),
            // Split bill: what parts have paid so far and what is left.
            'paid_amount'    => $order->paidAmount(),
            'balance'        => $order->balance(),
            'split_mode'     => $order->payments->first()?->mode,
            'parts_paid'     => $order->payments->pluck('sale_id')->unique()->count(),
            'items'          => $this->formatItems($order->items, $paidQty),
            'created_at'     => $order->created_at?->toIso8601String(),
        ];
    }

    /**
     * The lines of an order; a combo carries its dishes in combo_items and shows
     * the step the slowest of them is at.
     *
     * @param  ?list<int>  $only  just these lines (the ones just added)
     */
    private function formatItems(Collection $all, array $paidQty, ?array $only = null): array
    {
        $parts = $all->whereNotNull('combo_parent_id')->groupBy('combo_parent_id');

        return $all->whereNull('combo_parent_id')
            ->filter(fn (OrderItem $i) => $only === null || in_array((int) $i->id, $only, true))
            ->sortBy('id')
            ->map(function (OrderItem $i) use ($parts, $paidQty) {
                $row  = $this->formatItem($i, $paidQty[$i->id] ?? 0);
                $mine = $parts->get($i->id);
                if ($mine) {
                    $row['combo_items'] = $mine->sortBy('id')->map(fn (OrderItem $p) => $this->formatItem($p))->values()->all();
                    $row['status']      = OrderService::comboStep($mine);
                }

                return $row;
            })
            ->values()->all();
    }

    private function formatItem(OrderItem $i, int $paidQuantity = 0): array
    {
        return [
            'id'            => (int) $i->id,
            'menu_item_id'  => $i->menu_item_id ? (int) $i->menu_item_id : null,
            // Set on an Inventory product line: no kitchen, stock already taken
            'product_id'    => $i->product_id ? (int) $i->product_id : null,
            // An outsourced dish that skips the kitchen
            'no_kitchen'    => (bool) $i->no_kitchen,
            'name'          => $i->name,
            'quantity'      => (int) $i->quantity,
            'unit_price'    => round((float) $i->unit_price, 2),
            'line_total'    => $i->lineTotal(),
            'notes'         => $i->notes,
            // Picked options, e.g. [{group: "Size", name: "Large", price: 300}]
            'options'       => $i->options ?? [],
            'options_label' => $i->optionsLabel(),
            'status'        => $i->status,
            'paid_quantity' => $paidQuantity,
        ];
    }
}
