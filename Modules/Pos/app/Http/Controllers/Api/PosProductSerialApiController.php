<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Models\SaleItem;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductSerial;
use Modules\Product\Services\ProductSerialService;

/**
 * Serial numbers of serial-tracked products (desktop: product Serial Numbers dialog,
 * POS serial picker, Serial Lookup screen, offline serial list, flagged offline sales).
 */
class PosProductSerialApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly ProductSerialService $serials,
    ) {
    }

    /** GET online/products/{id}/serials?status=in_stock&q=&branch_id= */
    public function index(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $product  = $this->productOr404($business, $id);

        $branchId = $request->query('branch_id') ?? $request->header('X-Branch-Id');
        $status   = $request->query('status');
        $list     = $this->serials->listForProduct(
            $product,
            is_string($status) && $status !== '' ? $status : null,
            is_string($request->query('q')) ? $request->query('q') : null,
            is_numeric($branchId) && $status === ProductSerial::STATUS_IN_STOCK ? (int) $branchId : null,
            (int) $request->query('limit', 500),
        );

        $counts = ProductSerial::query()
            ->where('product_id', $product->id)
            ->selectRaw('status, COUNT(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        return response()->json([
            'data' => $list->map(fn (ProductSerial $s) => $this->serials->format($s))->values(),
            'meta' => [
                'product_id'   => (int) $product->id,
                'track_serial' => (bool) $product->track_serial,
                'stock'        => (float) $product->stock_quantity,
                'counts'       => [
                    'in_stock'   => (int) ($counts[ProductSerial::STATUS_IN_STOCK] ?? 0),
                    'sold'       => (int) ($counts[ProductSerial::STATUS_SOLD] ?? 0),
                    'in_transit' => (int) ($counts[ProductSerial::STATUS_IN_TRANSIT] ?? 0),
                ],
            ],
        ]);
    }

    /**
     * POST online/products/{id}/serials {serial_numbers: [..] | "text"}
     * Records serials for units already in stock (stock quantity is not changed).
     */
    public function store(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');
        $product = $this->productOr404($business, $id);

        $request->validate([
            'serial_numbers' => ['required'],
            'branch_id'      => ['nullable', 'integer', 'min:1'],
            'product_stock_layer_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $branchId = $request->input('branch_id') ?? $request->header('X-Branch-Id');
        $layerId  = $request->input('product_stock_layer_id');

        try {
            $serials = $this->serials->parseList($request->input('serial_numbers'));
            if ($serials === []) {
                throw ValidationException::withMessages(['serial_numbers' => 'Enter at least one serial number.']);
            }
            // For one stock batch's units, or loose (not tied to a batch)
            $created = $layerId
                ? $this->serials->addToBatch($product, $serials, (int) $layerId)
                : $this->serials->addToStock($product, $serials, [
                    'branch_id' => is_numeric($branchId) ? (int) $branchId : null,
                    'source'    => 'manual',
                ]);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first() ?: $e->getMessage(), 'errors' => $e->errors()], 422);
        }

        $inStock = ProductSerial::query()
            ->where('product_id', $product->id)
            ->where('status', ProductSerial::STATUS_IN_STOCK)
            ->count();

        return response()->json([
            'message' => $created->count() === 1 ? '1 serial number added.' : $created->count().' serial numbers added.',
            'data'    => $created->map(fn (ProductSerial $s) => $this->serials->format($s))->values(),
            'meta'    => [
                'in_stock' => $inStock,
                // More serials than units in stock usually means stock needs adding too
                'more_than_stock' => $inStock > (float) $product->stock_quantity + 0.0005,
            ],
        ], 201);
    }

    /** DELETE online/products/{id}/serials/{serialId}: an in-stock serial added by mistake. */
    public function destroy(Request $request, int $id, int $serialId): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');
        $product = $this->productOr404($business, $id);

        $serial = ProductSerial::query()->where('product_id', $product->id)->whereKey($serialId)->first();
        if ($serial === null) {
            return response()->json(['message' => 'Serial number not found.'], 404);
        }

        try {
            $this->serials->remove($serial);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }

        return response()->json(['message' => 'Serial number removed.']);
    }

    /**
     * GET online/serials/in-stock: every in-stock serial of the business, compact,
     * for the desktop's offline copy. {p: product_id, s: serial, b: branch_id}
     */
    public function inStock(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $rows = ProductSerial::query()
            ->where('business_id', $business->id)
            ->where('status', ProductSerial::STATUS_IN_STOCK)
            ->orderBy('id')
            ->limit(50000)
            ->get(['product_id', 'serial_number', 'branch_id']);

        return response()->json([
            'data' => $rows->map(fn ($r) => [
                'p' => (int) $r->product_id,
                's' => $r->serial_number,
                'b' => $r->branch_id !== null ? (int) $r->branch_id : null,
            ])->values(),
            'synced_at' => now()->toIso8601String(),
        ]);
    }

    /** GET online/serials/lookup?q= : who has a serial, on which bill, warranty left. */
    public function lookup(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        return response()->json([
            'data' => $this->serials->lookup($business, $q)
                ->map(fn (ProductSerial $s) => $this->serials->format($s, withHistory: true))
                ->values(),
        ]);
    }

    /** GET online/serials/conflicts : offline sales whose serial was already sold. */
    public function conflicts(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json([
            'data' => $this->serials->conflicts($business)->map(fn (SaleItem $i) => [
                'id'            => (int) $i->id,
                'sale_id'       => (int) $i->pos_sale_id,
                'sale_number'   => $i->sale?->sale_number,
                'sold_at'       => $i->sale?->sold_at?->toIso8601String(),
                'customer_name' => $i->sale?->customer?->name,
                'product_id'    => $i->product_id !== null ? (int) $i->product_id : null,
                'product_name'  => $i->product_name,
                'serial_number' => $i->serial_number,
                // Where the same serial was sold first
                'first_sold_on' => $this->firstSoldOn($i),
            ])->values(),
        ]);
    }

    /** POST online/serials/conflicts/{saleItemId} {serial_number?}: fix or dismiss a flagged line. */
    public function resolveConflict(Request $request, int $saleItemId): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');

        $data = $request->validate([
            'serial_number' => ['nullable', 'string', 'max:120'],
        ]);

        $item = SaleItem::query()
            ->whereKey($saleItemId)
            ->where('serial_conflict', true)
            ->whereHas('sale', fn ($q) => $q->where('business_id', $business->id))
            ->with(['sale', 'product'])
            ->first();
        if ($item === null) {
            return response()->json(['message' => 'Flagged line not found.'], 404);
        }

        try {
            $item = $this->serials->resolveConflict($item, $data['serial_number'] ?? null);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'message' => filled($data['serial_number'] ?? null) ? 'Serial number corrected.' : 'Flag cleared.',
            'data'    => ['id' => (int) $item->id, 'serial_number' => $item->serial_number],
        ]);
    }

    private function firstSoldOn(SaleItem $item): ?string
    {
        if ($item->product_id === null || blank($item->serial_number)) {
            return null;
        }

        $row = ProductSerial::query()
            ->where('product_id', $item->product_id)
            ->where('serial_number', $item->serial_number)
            ->with(['saleItem.sale:id,sale_number', 'invoice:id,invoice_number'])
            ->first();

        return $row?->saleItem?->sale?->sale_number ?? $row?->invoice?->invoice_number;
    }

    private function productOr404(\Modules\Business\Models\Business $business, int $id): Product
    {
        $product = Product::query()->where('business_id', $business->id)->whereKey($id)->first();
        abort_if($product === null, 404, 'Product not found.');

        return $product;
    }
}
