<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Restaurant\Http\Controllers\Concerns\PagesLists;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Models\Ingredient;
use Modules\Restaurant\Models\IngredientBatch;
use Modules\Restaurant\Models\StockTransaction;
use Modules\Restaurant\Services\IngredientExpiryService;
use Modules\Restaurant\Services\IngredientStockService;

class IngredientApiController extends Controller
{
    use PagesLists, ResolvesRestaurantBusiness;

    public function __construct(
        private readonly IngredientStockService $stockService,
        private readonly IngredientExpiryService $expiry,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! ($business instanceof \Modules\Business\Models\Business)) {
            return response()->json(['error' => 'Business not found'], 404);
        }

        $this->expiry->expire($business);
        $batches = $this->expiry->batches($business);
        $search  = trim((string) $request->query('q', ''));

        $ingredients = Ingredient::where('business_id', $business->id)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->orderBy('name')
            ->get()
            ->map(fn ($i) => [
                'id'                  => $i->id,
                'name'                => $i->name,
                'unit'                => $i->unit,
                'quantity'            => (float) $i->quantity,
                'low_stock_threshold' => $i->low_stock_threshold ? (float) $i->low_stock_threshold : null,
                'cost_per_unit'       => (float) $i->cost_per_unit,
                'is_low_stock'        => $i->isLowStock(),
                'expiry_days'         => $i->expiry_days,
                'auto_waste_expired'  => $i->auto_waste_expired,
                // Stock with an expiry date, first to expire first; the rest of the quantity has none
                'batches'             => $batches->get($i->id, []),
            ]);

        return response()->json(['data' => $ingredients, 'today' => $this->expiry->today($business)]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! ($business instanceof \Modules\Business\Models\Business)) {
            return response()->json(['error' => 'Business not found'], 404);
        }

        $data = $request->validate([
            'name'                => ['required', 'string', 'max:255'],
            'unit'                => ['required', 'string', 'in:' . implode(',', array_keys(Ingredient::units()))],
            'quantity'            => ['required', 'numeric', 'min:0'],
            'low_stock_threshold' => ['nullable', 'numeric', 'min:0'],
            'cost_per_unit'       => ['nullable', 'numeric', 'min:0'],
            'expiry_days'         => ['nullable', 'integer', 'min:0', 'max:3650'],
            'auto_waste_expired'  => ['sometimes', 'boolean'],
        ]);

        $ingredient = DB::transaction(function () use ($data, $business) {
            $ingredient = Ingredient::create(array_merge($data, ['business_id' => $business->id]))->refresh();
            $this->expiry->receive($ingredient, (float) $ingredient->quantity, $this->expiry->defaultDay($ingredient));

            return $ingredient;
        });

        return response()->json(['data' => $ingredient], 201);
    }

    public function update(Request $request, Ingredient $ingredient): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! ($business instanceof \Modules\Business\Models\Business)) {
            return response()->json(['error' => 'Business not found'], 404);
        }
        if ((int) $ingredient->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'name'                => ['required', 'string', 'max:255'],
            'unit'                => ['required', 'string', 'in:' . implode(',', array_keys(Ingredient::units()))],
            'low_stock_threshold' => ['nullable', 'numeric', 'min:0'],
            'cost_per_unit'       => ['nullable', 'numeric', 'min:0'],
            'expiry_days'         => ['nullable', 'integer', 'min:0', 'max:3650'],
            'auto_waste_expired'  => ['sometimes', 'boolean'],
        ]);

        $ingredient->update($data);

        return response()->json(['data' => $ingredient]);
    }

    public function destroy(Request $request, Ingredient $ingredient): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! ($business instanceof \Modules\Business\Models\Business)) {
            return response()->json(['error' => 'Business not found'], 404);
        }
        if ((int) $ingredient->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $ingredient->delete();

        return response()->json(['message' => 'Deleted']);
    }

    public function stockIn(Request $request, Ingredient $ingredient): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! ($business instanceof \Modules\Business\Models\Business)) {
            return response()->json(['error' => 'Business not found'], 404);
        }
        if ((int) $ingredient->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'min:0.001'],
            'notes'    => ['nullable', 'string', 'max:500'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $this->stockService->addStock($ingredient, (float) $data['quantity'], $data['notes'] ?? '', array_key_exists('expires_on', $data) ? $data['expires_on'] : false);
        $ingredient->refresh();

        return response()->json(['data' => ['quantity' => (float) $ingredient->quantity]]);
    }

    /** Change the expiry dates of what is in stock, or give a date to stock that has none. */
    public function saveExpiry(Request $request, Ingredient $ingredient): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $ingredient->business_id === (int) $business->id, 404);

        $data = $request->validate([
            'dates'               => ['present', 'array', 'max:500'],
            'dates.*.batch_id'    => ['required', 'integer', 'distinct'],
            'dates.*.expires_on'  => ['present', 'nullable', 'date_format:Y-m-d'],
            'undated'             => ['nullable', 'array'],
            'undated.quantity'    => ['required_with:undated', 'numeric', 'min:0.001'],
            'undated.expires_on'  => ['required_with:undated', 'date_format:Y-m-d'],
        ]);
        $this->expiry->saveDates($ingredient, $data['dates'], $data['undated'] ?? null);

        return response()->json(['message' => 'Saved']);
    }

    /** Expired stock of an ingredient that does not go to Wastage by itself. */
    public function wasteExpired(Request $request, Ingredient $ingredient, IngredientBatch $batch): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        abort_unless((int) $ingredient->business_id === (int) $business->id && (int) $batch->ingredient_id === (int) $ingredient->id, 404);

        $this->expiry->wasteBatch($business, $batch);

        return response()->json(['data' => ['quantity' => (float) $ingredient->refresh()->quantity]]);
    }

    public function waste(Request $request, Ingredient $ingredient): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! ($business instanceof \Modules\Business\Models\Business)) {
            return response()->json(['error' => 'Business not found'], 404);
        }
        if ((int) $ingredient->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'quantity'   => ['required', 'numeric', 'min:0.001', 'max:99999999'],
            'reason'     => ['required', 'string', 'max:200'],
            'client_ref' => ['required', 'uuid'],
        ]);

        $this->stockService->recordWaste($ingredient, round((float) $data['quantity'], 3), '', $data['reason'], $data['client_ref']);
        $ingredient->refresh();

        return response()->json(['data' => ['quantity' => (float) $ingredient->quantity]]);
    }

    public function transactions(Request $request, Ingredient $ingredient): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! ($business instanceof \Modules\Business\Models\Business)) {
            return response()->json(['error' => 'Business not found'], 404);
        }
        if ((int) $ingredient->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $query = StockTransaction::where('ingredient_id', $ingredient->id)->latest()->latest('id');
        $transactions = $this->pageOf($request, 30, fn (int $size, ?int $page) => $query->paginate($size, ['*'], 'page', $page))
            ->through(fn (StockTransaction $t) => $t->toArray() + ['type_label' => $t->typeLabel()]);

        return response()->json($transactions);
    }
}
