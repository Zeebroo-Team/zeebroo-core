<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Services\HotelPurchaseService;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\GrnPaymentSettlementService;
use Modules\Purchase\Services\KindGrnService;

/** Services & Items > Buy items: what was bought, a new purchase, and sending things back. Same answers as the restaurant's OutsourceApiController. */
class PurchaseApiController extends HotelApiController
{
    public function __construct(private readonly HotelPurchaseService $purchases, private readonly KindGrnService $kinds, private readonly GrnPaymentSettlementService $payments) {}

    /** What can be bought: the items with a stock. */
    public function items(Request $request): JsonResponse
    {
        $business = $this->business($request);

        return response()->json(['data' => [
            'items' => HotelChargeItem::where('business_id', $business->id)->where('track_stock', true)->orderBy('name')->get()->map(fn (HotelChargeItem $i) => [
                'id' => (int) $i->id, 'name' => $i->name, 'track_stock' => true, 'stock' => $i->stock, 'last_cost' => $i->cost === null ? null : (float) $i->cost,
            ])->values(),
            'suppliers'      => Supplier::where('business_id', $business->id)->orderBy('name')->get(['id', 'name'])->map(fn (Supplier $s) => ['id' => (int) $s->id, 'name' => $s->name])->values(),
            'payment_source' => $this->payments->defaultPaymentSource($business),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $filters = $request->validate($this->kinds->listRules());

        return response()->json($this->kinds->list($business, GoodsReceiveNote::KIND_HOTEL, $filters, $this->perPage($request) ?? 20, true));
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->business($request);
        $data = $request->validate($this->kinds->createRules($business) + [
            'items.*.item_id'   => ['required', 'integer', 'distinct'],
            'items.*.quantity'  => ['required', 'integer', 'min:1', 'max:'.HotelChargeItem::STOCK_MAX],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ], ['items.required' => 'Add at least one item.', 'pay_amount.required_if' => 'Enter how much you paid.']);
        $grn = $this->purchases->create($business, $this->user($request, $business), $data, $data['items']);

        return response()->json(['data' => ['id' => (int) $grn->id, 'grn_number' => $grn->grn_number, 'approval_status' => $grn->approval_status]], 201);
    }

    /** What of a purchase can still go back to the supplier. */
    public function returnable(Request $request, int $grn): JsonResponse
    {
        $grn = $this->find($request, $grn);

        return response()->json(['data' => $grn->items()->get()->map(fn ($line) => [
            'id' => (int) $line->id, 'name' => $line->item_name, 'received' => (float) $line->quantity_received, 'returned' => (float) $line->quantity_returned,
            'unit_cost' => (float) $line->unit_cost, 'returnable' => $this->purchases->returnable($grn, $line),
        ])->values()]);
    }

    public function giveBack(Request $request, int $grn): JsonResponse
    {
        $grn = $this->find($request, $grn);
        $data = $request->validate([
            'items'            => ['required', 'array', 'min:1'],
            'items.*.id'       => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ], ['items.required' => 'Choose what to return.']);

        return response()->json(['data' => $this->kinds->returned($this->purchases->returnItems($grn, $data['items'], $this->by($request)))]);
    }

    private function find(Request $request, int $id): GoodsReceiveNote
    {
        return GoodsReceiveNote::where('business_id', $this->business($request)->id)->where('kind', GoodsReceiveNote::KIND_HOTEL)->findOrFail($id);
    }
}
