<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Product\Models\ProductUnit;
use Modules\Product\Services\ProductUnitService;

class PosProductUnitApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(private readonly ProductUnitService $service) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $units = $this->service->listForBusiness($business)->loadCount('products');

        return response()->json([
            'data' => $units->map(fn (ProductUnit $u) => $this->format($u))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $data = $request->validate([
            'name'         => [
                'required', 'string', 'max:80',
                Rule::unique('product_units', 'name')->where('business_id', $business->id),
            ],
            'abbreviation' => ['nullable', 'string', 'max:20'],
            'is_active'    => ['boolean'],
        ], $this->validationMessages());

        $unit = $this->service->create($business, $data);

        return response()->json(['data' => $this->format($unit->loadCount('products'))], 201);
    }

    public function update(Request $request, ProductUnit $productUnit): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        abort_unless((int) $productUnit->business_id === (int) $business->id, 404);

        $data = $request->validate([
            'name'         => [
                'sometimes', 'required', 'string', 'max:80',
                Rule::unique('product_units', 'name')
                    ->where('business_id', $business->id)
                    ->ignore($productUnit->id),
            ],
            'abbreviation' => ['nullable', 'string', 'max:20'],
            'is_active'    => ['boolean'],
        ], $this->validationMessages());

        $unit = $this->service->update($productUnit, $data);

        return response()->json(['data' => $this->format($unit->loadCount('products'))]);
    }

    public function destroy(Request $request, ProductUnit $productUnit): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        abort_unless((int) $productUnit->business_id === (int) $business->id, 404);

        if ($productUnit->products()->exists()) {
            return response()->json([
                'message' => 'This unit is used by products, so it can\'t be deleted. Change the unit on those products first, or deactivate it instead.',
            ], 422);
        }

        $this->service->delete($productUnit);

        return response()->json(['message' => 'Unit deleted.']);
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(): array
    {
        return [
            'name.required'    => 'Enter a unit name.',
            'name.max'         => 'Unit name must be 80 characters or less. Use a short unit like pcs, kg or box.',
            'name.unique'      => 'A unit with this name already exists.',
            'abbreviation.max' => 'Unit abbreviation must be 20 characters or less.',
        ];
    }

    private function format(ProductUnit $u): array
    {
        return [
            'id'             => $u->id,
            'name'           => $u->name,
            'abbreviation'   => $u->abbreviation,
            'display_label'  => $u->displayLabel(),
            'is_active'      => (bool) $u->is_active,
            'sort_order'     => $u->sort_order,
            'products_count' => $u->products_count ?? 0,
        ];
    }
}
