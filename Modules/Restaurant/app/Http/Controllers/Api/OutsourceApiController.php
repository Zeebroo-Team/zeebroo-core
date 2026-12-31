<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\GrnPaymentSettlementService;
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
        $f = $request->validate([
            'q'           => ['nullable', 'string', 'max:120'],
            'payment'     => ['nullable', Rule::in(['all', 'paid', 'partial', 'due'])],
            'supplier_id' => ['nullable', 'integer'],
            'from'        => ['nullable', 'date_format:Y-m-d'],
            'to'          => ['nullable', 'date_format:Y-m-d'],
            'page'        => ['nullable', 'integer', 'min:1'],
        ]);

        $query = GoodsReceiveNote::where('business_id', $business->id)->where('kind', GoodsReceiveNote::KIND_OUTSOURCE)
            ->when($f['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($f['from'] ?? null, fn ($q, $day) => $q->whereDate('received_date', '>=', $day))
            ->when($f['to'] ?? null, fn ($q, $day) => $q->whereDate('received_date', '<=', $day));
        if (($text = trim((string) ($f['q'] ?? ''))) !== '') {
            $like = '%' . addcslashes($text, '%_\\') . '%';
            $query->where(fn ($q) => $q->where('grn_number', 'like', $like)->orWhere('reference', 'like', $like)
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like))
                ->orWhereHas('items', fn ($i) => $i->where('item_name', 'like', $like)));
        }

        // Nothing is owed for a GRN that was rejected
        $due = fn (GoodsReceiveNote $g) => $g->approval_status === 'rejected' ? 0.0 : $g->amountOutstanding();
        $all = $query->withSum('ledgerTransactions as ledger_paid_total', 'amount')->orderByDesc('received_date')->orderByDesc('id')->get()
            ->filter(fn (GoodsReceiveNote $g) => match ($f['payment'] ?? 'all') {
                'paid'    => $g->paymentStatus() === GrnPaymentSettlementService::STATUS_PAID_FULL,
                'partial' => $due($g) > 0 && $g->paymentStatus() === GrnPaymentSettlementService::STATUS_PAID_PARTIAL,
                'due'     => $due($g) > 0,
                default   => true,
            })->values();

        $sent  = $this->sentPageSize($request);
        $size  = $sent ?? self::GRNS_PER_PAGE;
        $pages = max(1, (int) ceil($all->count() / $size));
        // An older app adds page after page to its list, so it must not get the last one again
        $page  = $sent ? min((int) ($f['page'] ?? 1), $pages) : (int) ($f['page'] ?? 1);
        $rows  = $all->forPage($page, $size)->values()->load(['supplier', 'items']);

        return response()->json([
            'data' => $rows->map(fn (GoodsReceiveNote $g) => [
                'id'              => (int) $g->id,
                'grn_number'      => $g->grn_number,
                'received_date'   => $g->received_date?->toDateString(),
                'supplier_name'   => $g->supplier?->name,
                'items'           => $g->items->map(fn ($i) => ['name' => $i->item_name, 'quantity' => (float) $i->quantity_received])->values(),
                'total'           => round((float) $g->total, 2),
                'outstanding'     => $due($g),
                'payment_status'  => $g->paymentStatus(),
                'approval_status' => $g->approval_status,
            ])->values(),
            'meta' => [
                'count'       => $all->count(),
                'total'       => round($all->reject(fn ($g) => $g->approval_status === 'rejected')->sum(fn ($g) => (float) $g->total), 2),
                'outstanding' => round($all->sum($due), 2),
                'page'        => $page,
                'pages'       => $pages,
                'per_page'    => $size,
            ],
        ]);
    }

    public function storeGrn(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $data = $request->validate([
            'supplier_id'          => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('business_id', $business->id)],
            'branch_id'            => ['nullable', 'integer', Rule::exists('branches', 'id')->where('business_id', $business->id)],
            'received_date'        => ['required', 'date_format:Y-m-d'],
            'reference'            => ['nullable', 'string', 'max:120'],
            'notes'                => ['nullable', 'string', 'max:5000'],
            'payment_method'       => ['required', Rule::in(['cash', 'credit', 'cheque'])],
            'payment_reference'    => ['nullable', 'string', 'max:120'],
            'cheque_due_date'      => ['nullable', 'date'],
            'payment_option'       => ['nullable', Rule::in(['full', 'partial'])],
            'pay_amount'           => ['required_if:payment_option,partial', 'nullable', 'numeric', 'min:0.01'],
            'deduct_account_id'    => ['nullable', 'integer'],
            'payment_terms_days'   => ['nullable', 'integer', 'min:1', 'max:3650'],
            'tz'                   => ['nullable', 'string', 'max:64'],
            'items'                => ['required', 'array', 'min:1', 'max:200'],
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

        return response()->json(['data' => [
            'id'              => (int) $grn->id,
            'returned_total'  => round((float) $grn->returned_total, 2),
            'total'           => round((float) $grn->total, 2),
            'outstanding'     => $this->payments->amountOutstanding($grn),
            'supplier_credit' => $grn->supplierCredit(),
        ]]);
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
