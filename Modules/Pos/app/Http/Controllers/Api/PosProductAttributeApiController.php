<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Product\Models\ProductAttribute;
use Modules\Product\Services\ProductAttributeService;

/**
 * Variant attribute library (Inventory -> Variants): Color, Size ... and their values.
 */
class PosProductAttributeApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(private readonly ProductAttributeService $service) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json([
            'data' => $this->service->list($business)
                ->map(fn (ProductAttribute $a) => $this->service->format($a))
                ->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');

        $data = $this->validated($request, true);

        try {
            $attribute = $this->service->create($business, $data);
        } catch (ValidationException $e) {
            return $this->invalid($e);
        }

        return response()->json([
            'message' => 'Variant attribute added.',
            'data'    => $this->service->format($attribute),
        ], 201);
    }

    public function update(Request $request, ProductAttribute $attribute): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');
        abort_unless((int) $attribute->business_id === (int) $business->id, 404);

        $data = $this->validated($request, false);

        try {
            $attribute = $this->service->update($business, $attribute, $data);
        } catch (ValidationException $e) {
            return $this->invalid($e);
        }

        return response()->json([
            'message' => 'Variant attribute saved.',
            'data'    => $this->service->format($attribute),
        ]);
    }

    public function destroy(Request $request, ProductAttribute $attribute): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'inv_products');
        abort_unless((int) $attribute->business_id === (int) $business->id, 404);

        try {
            $this->service->delete($attribute);
        } catch (ValidationException $e) {
            return $this->invalid($e);
        }

        return response()->json(['message' => 'Variant attribute deleted.']);
    }

    /** Main products whose variants use this attribute, with each variant's value. */
    public function products(Request $request, ProductAttribute $attribute): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $attribute->business_id === (int) $business->id, 404);

        return response()->json([
            'data' => $this->service->productsUsing($business, $attribute),
        ]);
    }

    /** Suggested code for a name, so the desktop form can prefill the code box. */
    public function suggestCode(Request $request): JsonResponse
    {
        $this->businessOrAbort($request);

        $data = $request->validate([
            'name'    => ['required', 'string', 'max:80'],
            'taken'   => ['nullable', 'array', 'max:500'],
            'taken.*' => ['string', 'max:20'],
        ]);

        return response()->json([
            'data' => ['code' => $this->service->generateCode($data['name'], $data['taken'] ?? [])],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'name'           => [$creating ? 'required' : 'sometimes', 'string', 'max:80'],
            'code'           => ['nullable', 'string', 'max:20'],
            'values'         => [$creating ? 'nullable' : 'sometimes', 'array', 'max:200'],
            'values.*.id'    => ['nullable', 'integer'],
            'values.*.name'  => ['required', 'string', 'max:80'],
            'values.*.code'  => ['nullable', 'string', 'max:20'],
        ]);
    }

    private function invalid(ValidationException $e): JsonResponse
    {
        $errors = $e->errors();

        return response()->json([
            'message' => collect($errors)->flatten()->first() ?: 'Could not save.',
            'errors'  => $errors,
        ], 422);
    }
}
