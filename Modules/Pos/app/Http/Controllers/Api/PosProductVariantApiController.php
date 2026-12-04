<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Product\Models\Product;
use Modules\Product\Services\ProductVariantService;

/**
 * Variants of a main product (Pricing & Stock tab of the desktop product form).
 */
class PosProductVariantApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(private readonly ProductVariantService $variants) {}

    public function index(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $product = $business->products()->whereKey($id)->first();
        if ($product === null) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        return response()->json(['data' => $this->payload($product)]);
    }

    public function sync(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');

        $product = $business->products()->whereKey($id)->first();
        if ($product === null) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        $data = $request->validate([
            'attribute_ids'                   => ['required', 'array', 'min:1', 'max:'.ProductVariantService::MAX_ATTRIBUTES],
            'attribute_ids.*'                 => ['integer'],
            'variants'                        => ['required', 'array', 'min:1', 'max:'.ProductVariantService::MAX_VARIANTS],
            'variants.*.id'                   => ['nullable', 'integer'],
            'variants.*.value_ids'            => ['required', 'array', 'min:1'],
            'variants.*.value_ids.*'          => ['integer'],
            'variants.*.sku'                  => ['nullable', 'string', 'max:120'],
            'variants.*.unit_price'           => ['required', 'numeric', 'min:0'],
            'variants.*.cost_price'           => ['nullable', 'numeric', 'min:0'],
            'variants.*.wholesale_price'      => ['nullable', 'numeric', 'min:0'],
            'variants.*.loyalty_price'           => ['nullable', 'numeric', 'min:0'],
            'variants.*.loyalty_wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.is_active'            => ['nullable', 'boolean'],
            'variants.*.file_manager_file_id' => ['nullable', 'integer'],
            'variants.*.opening_quantity'     => ['nullable', 'numeric', 'min:0'],
        ]);

        $branchId = $request->input('branch_id') ?? $request->query('branch') ?? $request->header('X-Branch-Id');
        $branchId = is_numeric($branchId) ? (int) $branchId : null;

        try {
            $this->variants->sync($business, $product, $data['attribute_ids'], $data['variants'], $branchId);
        } catch (ValidationException $e) {
            $errors = $e->errors();

            return response()->json([
                'message' => collect($errors)->flatten()->first() ?: 'Could not save variants.',
                'errors'  => $errors,
            ], 422);
        }

        return response()->json([
            'message' => 'Variants saved.',
            'data'    => $this->payload($product->fresh()),
        ]);
    }

    public function destroy(Request $request, int $id, int $variantId): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');

        $variant = $business->products()->whereKey($variantId)->where('parent_product_id', $id)->first();
        if ($variant === null) {
            return response()->json(['message' => 'Variant not found.'], 404);
        }

        try {
            $this->variants->deleteVariant($variant);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first(),
                'errors'  => $e->errors(),
            ], 422);
        }

        return response()->json(['message' => 'Variant deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Product $product): array
    {
        $variants = $product->variants()->with(['variantValues', 'imageFile'])->get();

        return [
            'product_id'    => (int) $product->id,
            'name'          => $product->name,
            'sku'           => $product->sku,
            'has_variants'  => (bool) $product->has_variants,
            'attribute_ids' => array_map('intval', (array) ($product->variant_attribute_ids ?? [])),
            'image_url'     => $product->imageUrl(),
            'variants'      => $variants->map(fn (Product $v) => $this->variants->formatVariant($v))->values()->all(),
        ];
    }
}
