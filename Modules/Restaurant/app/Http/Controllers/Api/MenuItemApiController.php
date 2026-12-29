<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Models\Ingredient;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Services\DeliveryServiceCatalog;
use Modules\Restaurant\Services\MenuComboService;
use Modules\Restaurant\Services\MenuOptionService;
use Modules\Restaurant\Services\MenuService;
use Modules\Restaurant\Services\OutsourceStockService;

class MenuItemApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function __construct(
        private readonly MenuService $menu,
        private readonly MenuOptionService $options,
        private readonly MenuComboService $combos,
        private readonly DeliveryServiceCatalog $delivery,
        private readonly OutsourceStockService $outsourced,
    ) {}

    private function resolveBusiness(Request $request): Business|JsonResponse
    {
        $b = $this->requireBusiness($request);
        return $b instanceof Business ? $b : response()->json(['error' => 'Business not found'], 404);
    }

    public function index(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $this->outsourced->levels($business); // expired food out of stock first

        $q      = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $catId  = $request->query('category') ? (int) $request->query('category') : null;

        $paginator = $this->menu->itemsForBusiness($business, $q, $status, $catId);

        return response()->json([
            'data' => collect($paginator->items())->map(fn ($i) => $this->format($i)),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
                'per_page'     => $paginator->perPage(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $data = $this->validated($request, $business);
        $item = $this->menu->createItem($business, $data);
        $item->refresh()->load(['categories', 'imageFile']);

        return response()->json(['data' => $this->format($item)], 201);
    }

    public function show(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $menuItem->load(['categories', 'imageFile']);

        return response()->json(['data' => $this->format($menuItem)]);
    }

    public function update(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $this->validated($request, $business);
        $this->menu->updateItem($menuItem, $data, $business);
        if ($menuItem->wasChanged(['is_outsourced', 'outsource_track_stock'])) {
            $this->outsourced->settingsChanged($menuItem);
        }

        return response()->json(['data' => $this->format($menuItem->fresh(['categories', 'imageFile']))]);
    }

    public function destroy(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $this->menu->deleteItem($menuItem);

        return response()->json(['success' => true]);
    }

    public function toggleAvailability(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $menuItem->update(['is_available' => ! $menuItem->is_available]);

        return response()->json(['data' => ['is_available' => $menuItem->is_available]]);
    }

    public function getIngredients(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $rows = $menuItem->ingredients()->get()->map(fn ($i) => [
            'id'                => (int) $i->id,
            'name'              => $i->name,
            'unit'              => $i->unit,
            'quantity_required' => (float) $i->pivot->quantity_required,
        ]);

        return response()->json(['data' => $rows->values()]);
    }

    public function syncIngredients(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $rows = $request->validate([
            'ingredients'                    => ['present', 'array'],
            'ingredients.*.ingredient_id'    => ['required', 'integer'],
            'ingredients.*.quantity_required' => ['required', 'numeric', 'min:0.001'],
        ])['ingredients'];

        $sync = [];
        foreach ($rows as $row) {
            $id = (int) $row['ingredient_id'];
            // Ensure ingredient belongs to this business
            if (Ingredient::where('id', $id)->where('business_id', $business->id)->exists()) {
                $sync[$id] = ['quantity_required' => (float) $row['quantity_required']];
            }
        }

        $menuItem->ingredients()->sync($sync);

        return response()->json(['success' => true]);
    }

    public function getOptions(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return response()->json(['data' => $menuItem->option_groups ?? []]);
    }

    /** Replace the item's option groups ("Size: pick 1", "Extras: up to 3"). */
    public function syncOptions(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'option_groups'                   => ['present', 'array', 'max:' . MenuOptionService::MAX_GROUPS],
            'option_groups.*.id'              => ['nullable', 'string', 'max:36'],
            'option_groups.*.name'            => ['required', 'string', 'max:60'],
            'option_groups.*.min'             => ['nullable', 'integer', 'min:0'],
            'option_groups.*.max'             => ['nullable', 'integer', 'min:0'],
            'option_groups.*.options'         => ['required', 'array', 'min:1', 'max:' . MenuOptionService::MAX_OPTIONS],
            'option_groups.*.options.*.id'    => ['nullable', 'string', 'max:36'],
            'option_groups.*.options.*.name'  => ['required', 'string', 'max:60'],
            'option_groups.*.options.*.price' => ['nullable', 'numeric', 'min:-9999999', 'max:9999999'],
        ], [
            'option_groups.*.name.required'           => 'Every option group needs a name.',
            'option_groups.*.options.required'        => 'Every option group needs at least one choice.',
            'option_groups.*.options.min'             => 'Every option group needs at least one choice.',
            'option_groups.*.options.*.name.required' => 'Every choice needs a name.',
        ]);

        $groups = $this->options->sanitize($data['option_groups']);
        $menuItem->update(['option_groups' => $groups ?: null]);

        return response()->json(['data' => $groups]);
    }

    /** Dishes a combo can be made of: every dish that is not a combo itself. */
    public function comboDishes(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $dishes = MenuItem::where('business_id', $business->id)->with('category')->orderBy('name')->get()
            ->reject(fn (MenuItem $m) => $m->isCombo())
            ->map(fn (MenuItem $m) => [
                'id'       => (int) $m->id,
                'name'     => $m->name,
                'price'    => (float) $m->price,
                'category' => $m->category?->name,
            ])->values();

        return response()->json(['data' => $dishes]);
    }

    /** The combo's groups for the menu editor: [{id, name, choices: [{menu_item_id, price}]}]. */
    public function getCombo(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return response()->json(['data' => $menuItem->combo_groups ?? []]);
    }

    /** Make the dish a combo (groups of dishes to pick from), or a plain dish again (no groups). */
    public function syncCombo(Request $request, MenuItem $menuItem): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if ((int) $menuItem->business_id !== (int) $business->id) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $data = $request->validate([
            'combo_groups'                          => ['present', 'array', 'max:' . MenuComboService::MAX_GROUPS],
            'combo_groups.*.id'                     => ['nullable', 'string', 'max:36'],
            'combo_groups.*.name'                   => ['nullable', 'string', 'max:60'],
            'combo_groups.*.choices'                => ['required', 'array', 'min:1', 'max:' . MenuComboService::MAX_CHOICES],
            'combo_groups.*.choices.*.menu_item_id' => ['required', 'integer'],
            'combo_groups.*.choices.*.price'        => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ], [
            'combo_groups.*.choices.required' => 'Every part of the combo needs at least one dish.',
            'combo_groups.*.choices.min'      => 'Every part of the combo needs at least one dish.',
        ]);

        // Other combos use this dish: it can't become a combo itself
        if ($data['combo_groups'] !== [] && MenuItem::where('business_id', $business->id)
            ->whereNotNull('combo_groups')->whereKeyNot($menuItem->getKey())->get()
            ->contains(fn (MenuItem $c) => in_array((int) $menuItem->id, $this->combos->dishIds([$c]), true))) {
            return response()->json(['message' => 'This dish is part of another combo, so it cannot be a combo itself.', 'errors' => ['combo_groups' => ['This dish is part of another combo, so it cannot be a combo itself.']]], 422);
        }

        $groups = $this->combos->sanitize($business, $menuItem, $data['combo_groups']);
        $menuItem->update(['combo_groups' => $groups ?: null]);

        return response()->json(['data' => $groups]);
    }

    private function validated(Request $request, Business $business): array
    {
        $data = $request->validate([
            'name'                  => ['required', 'string', 'max:255'],
            'description'           => ['nullable', 'string', 'max:3000'],
            'price'                 => ['required', 'numeric', 'min:0'],
            // Optional: wholesale, and prices of its own per delivery service
            'wholesale_price'            => ['sometimes', 'nullable', 'numeric', 'min:0.01', 'max:99999999'],
            'service_prices'             => ['sometimes', 'nullable', 'array'],
            'service_prices.*.price'     => ['nullable', 'numeric', 'min:0.01', 'max:99999999'],
            'service_prices.*.wholesale' => ['nullable', 'numeric', 'min:0.01', 'max:99999999'],
            // Bought ready made instead of cooked here
            'is_outsourced'         => ['sometimes', 'boolean'],
            'outsource_track_stock' => ['sometimes', 'boolean'],
            'outsource_oversell'    => ['sometimes', 'boolean'],
            'send_to_kitchen'       => ['sometimes', 'boolean'],
            'outsource_expiry_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:3650'],
            'outsource_supplier_id' => ['sometimes', 'nullable', 'integer', Rule::exists('suppliers', 'id')->where('business_id', $business->id)],
            'outsource_low_stock'   => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'is_available'          => ['nullable', 'boolean'],
            'prep_time_minutes'     => ['nullable', 'integer', 'min:1', 'max:9999'],
            'dietary_tags'          => ['nullable', 'array'],
            'dietary_tags.*'        => ['string', 'in:vegetarian,vegan,gluten_free,halal,spicy,nut_free,dairy_free'],
            'menu_category_ids'     => ['nullable', 'array'],
            'menu_category_ids.*'   => ['integer'],
            'file_manager_file_id'  => ['nullable', 'integer', 'exists:file_manager_files,id'],
        ], [
            'wholesale_price.min'            => 'The wholesale price must be more than 0. Leave it empty for none.',
            'service_prices.*.price.min'     => 'A delivery price must be more than 0. Leave it empty to use the normal price.',
            'service_prices.*.wholesale.min' => 'A wholesale price must be more than 0. Leave it empty for none.',
        ]);
        if (array_key_exists('service_prices', $data)) {
            $data['service_prices'] = $this->delivery->cleanPrices($business, $data['service_prices']);
        }

        return $data;
    }

    private function format(MenuItem $i): array
    {
        $imageUrl = null;
        if ($i->relationLoaded('imageFile') && $i->imageFile) {
            $imageUrl = $i->imageFile->publicUrl();
        }

        return [
            'id'                  => (int) $i->id,
            'name'                => $i->name,
            'description'         => $i->description,
            'price'               => (float) $i->price,
            'wholesale_price'     => $i->wholesale_price === null ? null : (float) $i->wholesale_price,
            'service_prices'      => (object) ($i->service_prices ?? []),
            'is_outsourced'         => (bool) $i->is_outsourced,
            'outsource_track_stock' => (bool) $i->outsource_track_stock,
            'outsource_oversell'    => (bool) $i->outsource_oversell,
            'send_to_kitchen'       => (bool) $i->send_to_kitchen,
            'outsource_expiry_days' => $i->outsource_expiry_days,
            'outsource_supplier_id' => $i->outsource_supplier_id ? (int) $i->outsource_supplier_id : null,
            'outsource_low_stock'   => $i->outsource_low_stock === null ? null : (float) $i->outsource_low_stock,
            // What is left; null = not outsourced or not counted
            'outsource_stock'       => $i->tracksOutsourcedStock() ? (float) $i->outsource_stock : null,
            'is_available'        => (bool) $i->is_available,
            'sold_out'            => $i->isSoldOut(),
            'prep_time_minutes'   => $i->prep_time_minutes,
            'prep_label'          => $i->prepLabel(),
            'dietary_tags'        => $i->dietary_tags ?? [],
            'option_groups'       => $i->option_groups ?? [],
            'combo_groups'        => $i->combo_groups ?? [],
            'is_combo'            => $i->isCombo(),
            'sort_order'          => (int) $i->sort_order,
            'file_manager_file_id' => $i->file_manager_file_id,
            'image_url'           => $imageUrl,
            'categories'          => $i->relationLoaded('categories')
                ? $i->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all()
                : [],
        ];
    }
}
