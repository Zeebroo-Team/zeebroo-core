<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Models\Menu;
use Modules\Restaurant\Services\MenuDesignService;

/**
 * Menu Designer for the desktop app. A body without menu_id is the main menu link.
 *
 * GET  /restaurant/menu-designer          every menu's design and address, and the choices
 * PUT  /restaurant/menu-designer          save one design, its address and the publish switch
 * POST /restaurant/menu-designer/preview  unsaved changes as HTML: the phone page or the printed menu
 */
class MenuDesignApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    public function __construct(private readonly MenuDesignService $designs) {}

    public function show(Request $request): JsonResponse
    {
        $business = $this->business($request);
        if ($business instanceof JsonResponse) return $business;

        return response()->json(['data' => $this->designs->payload($business)]);
    }

    public function update(Request $request): JsonResponse
    {
        $business = $this->business($request);
        if ($business instanceof JsonResponse) return $business;
        $menu = $this->menu($request, $business);
        if ($menu instanceof JsonResponse) return $menu;

        $data = $request->validate([
            'slug' => [
                'sometimes', 'required', 'string', 'min:3', 'max:70', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/D',
                Rule::unique('restaurant_menu_designs', 'slug')->ignore($this->designs->row($business, $menu)?->id),
            ],
            'is_public' => ['sometimes', 'boolean'],
            'design'    => ['sometimes', 'nullable', 'array'],
            'timezone'  => ['nullable', 'string', 'max:64'],
        ], [
            'slug.required' => 'Enter a web address for the menu.',
            'slug.min'      => 'The web address needs at least 3 characters.',
            'slug.regex'    => 'Use only small letters, numbers and single hyphens in the web address.',
            'slug.unique'   => 'That web address is already used. Try another one.',
        ]);
        $this->designs->save($business, $menu, $data);

        return response()->json(['data' => $this->designs->payload($business), 'message' => 'Menu design saved.']);
    }

    public function preview(Request $request): JsonResponse
    {
        $business = $this->business($request);
        if ($business instanceof JsonResponse) return $business;
        $menu = $this->menu($request, $business);
        if ($menu instanceof JsonResponse) return $menu;

        $data = $request->validate([
            'design' => ['nullable', 'array'],
            'view'   => ['nullable', Rule::in(['page', 'print'])],
            'paper'  => ['nullable', Rule::in(['a4', 'a5'])],
        ]);

        return response()->json(['data' => ['html' => view('restaurant::public-menu', $this->designs->previewData(
            $business, $menu, $data['design'] ?? null, $data['view'] ?? 'page', $data['paper'] ?? 'a4',
        ))->render()]]);
    }

    private function business(Request $request): Business|JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return response()->json(['error' => 'Business not found'], 404);
        }
        $this->abortUnlessPerm($request, $business, 'rst_menu');

        return $business;
    }

    private function menu(Request $request, Business $business): Menu|JsonResponse|null
    {
        $id = $request->validate(['menu_id' => ['nullable', 'integer']])['menu_id'] ?? null;
        if ($id === null) {
            return null;
        }

        return Menu::where('business_id', $business->id)->find($id)
            ?? response()->json(['error' => 'Not found', 'message' => 'This menu was deleted. Close the window and open it again.'], 404);
    }
}
