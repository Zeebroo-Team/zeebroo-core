<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Services\PosNotificationService;

class PosNotificationApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(private readonly PosNotificationService $service) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->service->syncForBusiness($business, is_string($tz = $request->query('tz')) ? $tz : null);

        $status = (string) $request->query('status', 'all');
        $limit = max(1, min(200, (int) $request->query('limit', 50)));

        return response()->json($this->service->list($business, $status, $limit, $request->user()?->id, $this->types($request), $this->hidden($request, $business)));
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->service->markRead($business, $id, $request->user()?->id);

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markUnread(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->service->markUnread($business, $id, $request->user()?->id);

        return response()->json(['message' => 'Notification marked as unread.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->service->markAllRead($business, $request->user()?->id, $this->types($request), $this->hidden($request, $business));

        return response()->json(['message' => 'All notifications marked as read.']);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->service->delete($business, $id, $request->user()?->id);

        return response()->json(['message' => 'Notification deleted.']);
    }

    public function clearAll(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->service->clearAll($business, $request->user()?->id, $this->types($request), $this->hidden($request, $business));

        return response()->json(['message' => 'All notifications cleared.']);
    }

    public function settingsShow(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json(['data' => $this->service->getSettings($business)]);
    }

    public function settingsUpdate(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        $validated = $request->validate([
            'large_sale_threshold' => 'nullable|numeric|min:0',
        ]);

        $this->service->updateSettings($business, $validated);

        return response()->json(['data' => $this->service->getSettings($business)]);
    }

    /** Alert types this staff member has no permission for. @return string[] */
    private function hidden(Request $request, Business $business): array
    {
        return $this->service->hiddenFrom($this->resolveMember($request, $business));
    }

    /**
     * Optional ?types=stock_out,stock_low (or types[]=...) filter. POS Lite sends the
     * types it has screens for, so its list, unread count, mark-all-read and clear-all
     * leave the full app's other alerts (CRM, Finance ...) alone. Null = every type.
     *
     * @return string[]|null
     */
    private function types(Request $request): ?array
    {
        $raw = $request->query('types');
        if ($raw === null || $raw === '' || $raw === []) {
            return null;
        }
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);
        $list = array_values(array_unique(array_filter(
            array_map(fn ($t) => trim((string) $t), $list),
            fn (string $t) => preg_match('/^[a-z0-9_]{1,64}$/', $t) === 1
        )));

        // A filter that was sent but held nothing valid matches nothing, never "all"
        return $list;
    }
}
