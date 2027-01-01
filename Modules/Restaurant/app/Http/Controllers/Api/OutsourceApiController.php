<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\GrnPaymentSettlementService;
use Modules\Purchase\Services\KindGrnService;
use Modules\Restaurant\Http\Controllers\Concerns\PagesLists;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\OutsourceBatch;
use Modules\Restaurant\Services\OutsourceGrnService;
use Modules\Restaurant\Services\OutsourceStockService;

/** Outsourced dishes (bought ready made): their stock, GRNs, returns and waste. */
class OutsourceApiController extends Controller
{
    use PagesLists, ResolvesRestaurantBusiness;

    private const GRNS_PER_PAGE = 50;

    public function __construct(
        private readonly OutsourceStockService $stock,
        private readonly OutsourceGrnService $grns,
        private readonly GrnPaymentSettlementService $payments,
        private readonly KindGrnService $kinds,
    ) {}

    /** Every outsourced dish with its stock, batches and usual supplier. */
    public function items(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->stock->expire($business);

        $batches   = $this->stock->openBatches($business);
        $suppliers = Supplier::where('business_id', $business->id)->orderBy('name')->get(['id', 'name']);

        $items = MenuItem::where('business_id', $business->id)->where('is_outsourced', true)->with('imageFile')->orderBy('name')->get()
            ->reject(fn (MenuItem $m) => $m->isCombo())
            ->map(fn (MenuItem $m) => [
                'id'          => (int) $m->id,
                'name'        => $m->name,
                'price'       => (float) $m->price,
                'image_url'   => $m->imageFile?->publicUrl(),
                'track_stock' => (bool) $m->outsource_track_stock,
                'stock'       => (float) $m->outsource_stock,
                'low_stock'   => $m->outsource_low_stock === null ? null : (float) $m->outsource_low_stock,
                'last_cost'   => $m->outsource_cost === null ? null : (float) $m->outsource_cost,
                'expiry_days' => $m->outsource_expiry_days,
                'supplier_id' => $suppliers->contains('id', $m->outsource_supplier_id) ? (int) $m->outsource_supplier_id : null,
                'batches'     => ($batches->get($m->id) ?? collect())->map(fn (OutsourceBatch $b) => [
                    'received_on' => $b->received_on->toDateString(),
                    'expires_on'  => $b->expires_on?->toDateString(),
                    'quantity'    => $b->quantity_remaining,
                ])->values(),
            ])->values();

        return response()->json(['data' => [
            'items'          => $items,
            'suppliers'      => $suppliers->map(fn (Supplier $s) => ['id' => (int) $s->id, 'name' => $s->name])->values(),
            'payment_source' => $this->payments->defaultPaymentSource($business),
        ]]);
    }

    /** Saved GRNs of outsourced dishes, newest first, with totals of everything the filters match. */
    public function grns(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $filters  = $request->validate($this->kinds->listRules());
        $sent     = $this->sentPageSize($request);

        // An older app adds page after page to its list, so it must not get the last one again
        return response()->json($this->kinds->list($business, GoodsReceiveNote::KIND_OUTSOURCE, $filters, $sent ?? self::GRNS_PER_PAGE, $sent !== null));
    }

    public function storeGrn(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $data = $request->validate($this->kinds->createRules($business) + [
            'tz'                   => ['nullable', 'string', 'max:64'],
            'items.*.menu_item_id' => ['required', 'integer'],
            'items.*.quantity'     => ['required', 'numeric', 'min:0.001', 'max:9999999'],
            'items.*.unit_cost'    => ['required', 'numeric', 'min:0', 'max:99999999'],
            'items.*.expires_on'   => ['nullable', 'date_format:Y-m-d'],
        ], ['items.required' => 'Add at least one item.', 'pay_amount.required_if' => 'Enter how much you paid.']);

        // Expiry follows the till's clock when the business has no timezone of its own
        if (! empty($data['tz']) && $business->getSetting(OutsourceStockService::KEY_TIMEZONE, null) !== $data['tz']
            && in_array($data['tz'], \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            $business->setSetting(OutsourceStockService::KEY_TIMEZONE, $data['tz']);
        }

        $grn = $this->grns->create($business, $request->user(), $data, $data['items']);

        return response()->json([
            'message' => "{$grn->grn_number} saved.",
            'data'    => ['id' => (int) $grn->id, 'grn_number' => $grn->grn_number, 'approval_status' => $grn->approval_status],
        ], 201);
    }

    /** What of a GRN can still go back to the supplier. */
    public function returnable(Request $request, GoodsReceiveNote $grn): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $grn->business_id === (int) $business->id && $grn->isOutsourced(), 404);
        $this->stock->expire($business);

        $batches = OutsourceBatch::whereIn('grn_item_id', $grn->items()->select('id'))->get()->keyBy('grn_item_id');

        return response()->json(['data' => $grn->items()->get()->map(function ($line) use ($batches, $grn) {
            $batch = $batches->get($line->id);

            return [
                'id'         => (int) $line->id,
                'name'       => $line->item_name,
                'received'   => (float) $line->quantity_received,
                'returned'   => (float) $line->quantity_returned,
                'unit_cost'  => (float) $line->unit_cost,
                'expired'    => (float) ($batch?->quantity_expired ?? 0),
                'returnable' => $grn->stock_applied ? $this->stock->returnable($line, $batch) : 0,
            ];
        })->values()]);
    }

    public function returnGrn(Request $request, GoodsReceiveNote $grn): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $grn->business_id === (int) $business->id, 404);

        $data = $request->validate([
            'items'            => ['required', 'array', 'min:1'],
            'items.*.id'       => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
        ], ['items.required' => 'Choose what to return.']);

        $grn = $this->grns->returnItems($grn, $data['items']);

        return response()->json(['data' => $this->kinds->returned($grn)]);
    }

    public function waste(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $menuItem->business_id === (int) $business->id, 404);

        $data = $request->validate([
            'quantity'   => ['required', 'numeric', 'min:0.001'],
            'reason'     => ['required', 'string', 'max:255'],
            'notes'      => ['nullable', 'string', 'max:500'],
            'client_ref' => ['nullable', 'string', 'max:64'],
        ]);
        $this->stock->recordWaste($menuItem, (float) $data['quantity'], $data['reason'], (string) ($data['notes'] ?? ''), $data['client_ref'] ?? null);

        return response()->json(['data' => ['stock' => (float) $menuItem->fresh()->outsource_stock]]);
    }
}
