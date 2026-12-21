<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Models\Menu;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Services\MenuService;
use Modules\Restaurant\Services\MenuSetService;

class MenuApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function __construct(
        private readonly MenuSetService $menus,
        private readonly MenuService $menuItems,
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

        return response()->json([
            'data' => $this->menus->forBusiness($business)->map(fn (Menu $m) => $this->format($m))->values(),
        ]);
    }

    /** Every dish and category, unpaged, for choosing what goes on a menu. */
    public function choices(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $items = MenuItem::where('business_id', $business->id)
            ->with('categories')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => [
                'categories' => $this->menuItems->categoriesForBusiness($business)
                    ->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name])->values(),
                'items'      => $items->map(fn (MenuItem $i) => [
                    'id'           => (int) $i->id,
                    'name'         => $i->name,
                    'price'        => (float) $i->price,
                    'is_available' => (bool) $i->is_available,
                    'category_ids' => $i->categories->pluck('id')->map(fn ($id) => (int) $id)->values(),
                ])->values(),
                'currency'   => (string) (get_settings('business.currency', '', $business) ?: ''),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $menu = $this->menus->create($business, $this->validated($request));

        return response()->json(['data' => $this->format($menu->fresh('items'))], 201);
    }

    public function update(Request $request, Menu $menu): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if (! $this->owns($business, $menu)) return $this->notFound();

        $this->menus->update($menu, $this->validated($request));

        return response()->json(['data' => $this->format($menu->fresh('items'))]);
    }

    public function setActive(Request $request, Menu $menu): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if (! $this->owns($business, $menu)) return $this->notFound();

        $this->menus->setActive($menu, (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active']);

        return response()->json(['data' => $this->format($menu->fresh('items'))]);
    }

    public function duplicate(Request $request, Menu $menu): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if (! $this->owns($business, $menu)) return $this->notFound();

        return response()->json(['data' => $this->format($this->menus->duplicate($menu)->fresh('items'))], 201);
    }

    public function reorder(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;

        $ids = $request->validate([
            'ids'   => ['required', 'array', 'max:200'],
            'ids.*' => ['integer', 'distinct'],
        ])['ids'];
        $this->menus->reorder($business, $ids);

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, Menu $menu): JsonResponse
    {
        $business = $this->resolveBusiness($request);
        if ($business instanceof JsonResponse) return $business;
        if (! $this->owns($business, $menu)) return $this->notFound();

        $this->menus->delete($menu);

        return response()->json(['success' => true]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'          => ['required', 'string', 'max:255'],
            'description'   => ['nullable', 'string', 'max:1000'],
            'is_active'     => ['nullable', 'boolean'],
            'days'          => ['nullable', 'array', 'max:7'],
            'days.*'        => ['integer', 'between:1,7'],
            'start_time'    => ['nullable', 'required_with:end_time', 'date_format:H:i'],
            'end_time'      => ['nullable', 'required_with:start_time', 'date_format:H:i', 'different:start_time'],
            'order_types'   => ['required', 'array', 'min:1'],
            'order_types.*' => [Rule::in(Menu::ORDER_TYPES)],
            'items'         => ['required', 'array', 'min:1', 'max:2000'],
            'items.*.id'    => ['required', 'integer'],
            'items.*.price' => ['nullable', 'numeric', 'min:0.01', 'max:9999999'],
        ], [
            'name.required'           => 'Enter a name for the menu.',
            'order_types.required'    => 'Choose at least one order type.',
            'items.required'          => 'Choose at least one item for the menu.',
            'items.*.price.min'       => 'A menu price must be more than 0. Leave it blank to use the normal price.',
            'start_time.required_with' => 'Enter the start time.',
            'end_time.required_with'  => 'Enter the end time.',
            'end_time.different'      => 'The start and end time cannot be the same.',
        ]);
    }

    private function owns(Business $business, Menu $menu): bool
    {
        return (int) $menu->business_id === (int) $business->id;
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['error' => 'Not found', 'message' => 'Menu not found.'], 404);
    }

    /** Same shape as the POS bootstrap, so the desktop reads menus one way. */
    public static function format(Menu $m): array
    {
        return [
            'id'          => (int) $m->id,
            'name'        => $m->name,
            'description' => $m->description,
            'is_active'   => (bool) $m->is_active,
            'days'        => $m->days,
            'start_time'  => $m->start_time,
            'end_time'    => $m->end_time,
            'order_types' => $m->order_types ?? [],
            'items'       => $m->items->map(fn (MenuItem $i) => [
                'id'    => (int) $i->id,
                'price' => $i->pivot->price !== null ? (float) $i->pivot->price : null,
            ])->values()->all(),
        ];
    }
}
