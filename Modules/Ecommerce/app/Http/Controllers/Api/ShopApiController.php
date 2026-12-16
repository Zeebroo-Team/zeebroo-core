<?php

namespace Modules\Ecommerce\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\CustomTemplateService;
use Modules\Ecommerce\Services\ShopApiService;

/**
 * Public Shop API (/api/v1/shop/{slug}): read by custom website templates and by exported
 * websites hosted on other servers (CORS is open for api/*). Orders, tracking and contact
 * messages use the same StorefrontController actions as the built-in website.
 */
class ShopApiController extends Controller
{
    public function __construct(private readonly ShopApiService $shop) {}

    public function store(string $slug): JsonResponse
    {
        return response()->json(['data' => $this->shop->store($this->find($slug))]);
    }

    public function catalog(string $slug): JsonResponse
    {
        return response()->json(['data' => $this->shop->catalog($this->find($slug))]);
    }

    /**
     * Saves a hosted template page's window.name (the cart and other zeebroo.js storage) for
     * its visitor. Sent as text/plain JSON {token, value, seq} so it is a simple CORS request
     * that also works with keepalive while the page is being left.
     */
    public function saveVisitorStorage(Request $request, string $slug, CustomTemplateService $templates): Response|JsonResponse
    {
        $store = Store::where('slug', $slug)->firstOrFail();
        $data  = json_decode((string) $request->getContent(), true);
        $token = is_array($data) && is_string($data['token'] ?? null) ? $data['token'] : '';
        $value = is_array($data) ? ($data['value'] ?? null) : null;
        $seq   = is_array($data) && is_numeric($data['seq'] ?? null) ? (int) $data['seq'] : 0;

        if (! $templates->validVisitorToken($store, $token) || ! is_string($value) || strlen($value) > CustomTemplateService::MAX_VISITOR_BYTES) {
            return response()->json(['message' => 'Invalid storage data.'], 422);
        }
        $templates->saveVisitorData($store, $token, $value, $seq);

        return response()->noContent();
    }

    private function find(string $slug): Store
    {
        return Store::where('slug', $slug)->with('business')->firstOrFail();
    }
}
