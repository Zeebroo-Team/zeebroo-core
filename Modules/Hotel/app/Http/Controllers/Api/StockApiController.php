<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Hotel\Models\HotelChargeItem;
use Modules\Hotel\Models\HotelStockMove;
use Modules\Hotel\Services\HotelStockService;

/** Stock of one item in Services & Items: the numbers, the history, and changes by hand. */
class StockApiController extends HotelApiController
{
    public function __construct(private readonly HotelStockService $stock) {}

    public function show(Request $request, int $item): JsonResponse
    {
        return $this->answer($request, $item, $this->business($request)->id);
    }

    public function store(Request $request, int $item): JsonResponse
    {
        $business = $this->business($request);
        $type = $request->input('type');
        $data = $request->validate([
            'type'     => ['required', Rule::in(['add', 'remove', 'count'])],
            'quantity' => ['required', 'integer', $type === 'count' ? 'min:0' : 'min:1', 'max:'.HotelChargeItem::STOCK_MAX],
            'reason'   => [Rule::requiredIf($type === 'remove'), 'nullable', 'string', 'max:200'],
        ]);
        $this->stock->adjust($business, $item, $data['type'], (int) $data['quantity'], $data['reason'] ?? null, $this->by($request));

        return $this->answer($request, $item, $business->id);
    }

    private function answer(Request $request, int $itemId, int $businessId): JsonResponse
    {
        $item = HotelChargeItem::where('business_id', $businessId)->findOrFail($itemId);
        $page = $this->pageOf($this->stock->history($item), $request);

        return response()->json(['data' => [
            'item'    => ['id' => (int) $item->id, 'name' => $item->name, 'kind' => $item->kind] + $item->stockInfo($this->stock->withGuests([$item->id])[$item->id] ?? 0),
            'history' => $page->getCollection()->map(fn (HotelStockMove $m) => [
                'id'          => (int) $m->id,
                'type'        => $m->type,
                'change'      => $m->change,
                'quantity'    => $m->quantity,
                'stock_after' => $m->stock_after,
                'reason'      => $m->reason,
                'room_name'   => $m->room_name,
                'by'          => $m->user_name,
                'at'          => $m->created_at?->toIso8601String(),
            ])->values(),
            'meta' => $this->pageMeta($page),
        ]]);
    }
}
