<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Product\Models\ProductDiscount;
use Modules\Product\Services\ProductDiscountService;

class PosProductDiscountApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly ProductDiscountService $service,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $q      = (string) $request->query('q', '');
        $status = $request->query('status', '');

        $query = $business->productDiscounts()
            ->with(['product', 'sellingUnit'])
            ->orderByDesc('created_at');

        if ($q !== '') {
            // Grouped, so the OR stays inside this business's discounts.
            $query->where(fn ($w) => $w
                ->whereHas('product', fn ($pq) => $pq->where('name', 'like', "%{$q}%"))
                ->orWhere('name', 'like', "%{$q}%"));
        }

        if ($status === 'active') {
            $today = now()->startOfDay();
            $query->where('is_active', true)
                  ->where(fn ($sq) => $sq->whereNull('starts_at')->orWhere('starts_at', '<=', $today))
                  ->where(fn ($sq) => $sq->whereNull('ends_at')->orWhere('ends_at', '>=', $today));
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $discounts = $query->get();

        return response()->json([
            'data' => $discounts->map(fn ($d) => $this->format($d)),
        ]);
    }

    public function productOptions(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $q       = (string) $request->query('q', '');
        $perPage = 30;
        // Discount / campaign pickers send include_main=1: a main product then
        // applies its discount to every variant. Without the flag (stock transfer
        // picker, older apps) main products stay out - they never hold stock.
        $includeMain = $request->boolean('include_main');

        $query = $business->products()
            ->with('sellingUnits')
            ->where('is_active', true)
            ->when(! $includeMain, fn ($q) => $q->where('has_variants', false))
            ->orderBy('name');

        if ($q !== '') {
            $query->where('name', 'like', "%{$q}%");
        }

        $products = $query->limit($perPage)->get();

        return response()->json([
            'data' => $products->map(function ($p) use ($includeMain) {
                $row = [
                    'id'           => $p->id,
                    'name'         => $p->name,
                    'selling_price'=> (float) ($p->unit_price ?? 0),
                    'selling_units' => $p->has_variants ? [] : $p->sellingUnits->map(fn ($su) => [
                        'id'           => $su->id,
                        'label'        => $su->label ?? $su->name,
                        'selling_price'=> (float) ($su->selling_price ?? 0),
                    ]),
                ];
                if ($includeMain) {
                    $row['sku'] = $p->sku;
                    $row['is_main'] = (bool) $p->has_variants;
                    if ($p->has_variants) {
                        $row['name'] = $p->name.' (all variants)';
                    }
                }

                return $row;
            }),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $data = $request->validate([
            'name'                   => 'required|string|max:191',
            'product_id'             => 'required|integer',
            'product_selling_unit_id'=> 'nullable|integer',
            'discount_type'          => 'required|in:flat,percentage',
            'discount_value'         => 'required|numeric|min:0.01',
            'starts_at'              => 'nullable|date',
            'ends_at'                => 'nullable|date|after_or_equal:starts_at',
            'is_active'              => 'boolean',
        ]);

        // Verify the product belongs to this business
        $product = $business->products()->find($data['product_id']);
        if (! $product) {
            return response()->json(['message' => 'Product not found.'], 404);
        }
        if ($error = $this->mainProductUnitError($product, $data['product_selling_unit_id'] ?? null)) {
            return $error;
        }

        $discount = $this->service->create($business, $data);
        $discount->load(['product', 'sellingUnit']);

        return response()->json([
            'message' => 'Discount created.',
            'data'    => $this->format($discount),
        ], 201);
    }

    public function update(Request $request, ProductDiscount $discount): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        if (! $this->service->discountForBusiness($business, $discount)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $data = $request->validate([
            'name'                   => 'sometimes|required|string|max:191',
            'product_id'             => 'sometimes|required|integer',
            'product_selling_unit_id'=> 'nullable|integer',
            'discount_type'          => 'sometimes|required|in:flat,percentage',
            'discount_value'         => 'sometimes|required|numeric|min:0.01',
            'starts_at'              => 'nullable|date',
            'ends_at'                => 'nullable|date|after_or_equal:starts_at',
            'is_active'              => 'boolean',
        ]);

        $targetProductId = $data['product_id'] ?? $discount->product_id;
        $targetProduct   = $business->products()->find($targetProductId);
        if (array_key_exists('product_id', $data) && ! $targetProduct) {
            return response()->json(['message' => 'Product not found.'], 404);
        }
        $targetUnitId = array_key_exists('product_selling_unit_id', $data) ? $data['product_selling_unit_id'] : $discount->product_selling_unit_id;
        if ($targetProduct && ($error = $this->mainProductUnitError($targetProduct, $targetUnitId))) {
            return $error;
        }

        $this->service->update($discount, $data);
        $discount->refresh()->load(['product', 'sellingUnit']);

        return response()->json([
            'message' => 'Discount updated.',
            'data'    => $this->format($discount),
        ]);
    }

    public function destroy(Request $request, ProductDiscount $discount): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        if (! $this->service->discountForBusiness($business, $discount)) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $this->service->delete($discount);

        return response()->json(['message' => 'Discount deleted.']);
    }

    /**
     * A main product's selling units are not shared with its variants, so a
     * discount on a main product is always on the base price.
     */
    private function mainProductUnitError($product, mixed $sellingUnitId): ?JsonResponse
    {
        if ($product->has_variants && ! empty($sellingUnitId)) {
            return response()->json([
                'message' => 'A discount on a product with variants applies to the base price of every variant. Leave the selling unit empty.',
                'errors'  => ['product_selling_unit_id' => ['Leave the selling unit empty for a product with variants.']],
            ], 422);
        }

        return null;
    }

    private function format(ProductDiscount $d): array
    {
        $isActive = $d->isCurrentlyActive();

        return [
            'id'                     => $d->id,
            'name'                   => $d->name,
            'product_id'             => $d->product_id,
            'product_name'           => $d->product
                ? $d->product->name.($d->product->has_variants ? ' (all variants)' : '')
                : '-',
            'product_selling_unit_id'=> $d->product_selling_unit_id,
            'selling_unit_label'     => $d->sellingUnit ? ($d->sellingUnit->label ?? $d->sellingUnit->name) : null,
            'discount_type'          => $d->discount_type,
            'discount_value'         => (float) $d->discount_value,
            'starts_at'              => $d->starts_at?->toDateString(),
            'ends_at'                => $d->ends_at?->toDateString(),
            'is_active'              => (bool) $d->is_active,
            'is_currently_active'    => $isActive,
            'original_price'         => (float) $d->originalPrice(),
            'discount_amount'        => (float) $d->discountAmount(),
            'final_price'            => (float) $d->finalPrice(),
        ];
    }
}
