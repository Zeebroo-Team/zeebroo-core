<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Restaurant\Http\Controllers\Concerns\PagesLists;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Services\OutsourceStockService;
use Modules\Restaurant\Services\WasteService;

/** Restaurant > Wastage (desktop): the list of everything thrown away, and one entry in full. */
class WasteApiController extends Controller
{
    use PagesLists, ResolvesRestaurantBusiness;

    private const MAX_DAYS = 366;

    public function __construct(
        private readonly WasteService $waste,
        private readonly OutsourceStockService $outsourced,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return response()->json(['error' => 'Business not found'], 404);
        }

        $filters = $request->validate([
            'from'   => ['required', 'date_format:Y-m-d'],
            'to'     => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'tz'     => ['nullable', 'string', 'max:64'],
            'source' => ['nullable', 'in:' . implode(',', array_keys(WasteService::SOURCES))],
            'reason' => ['nullable', 'string', 'max:255'],
            'q'      => ['nullable', 'string', 'max:100'],
            'page'   => ['nullable', 'integer', 'min:1'],
        ]);
        $filters['per_page'] = $this->sentPageSize($request);

        if (CarbonImmutable::parse($filters['from'])->diffInDays(CarbonImmutable::parse($filters['to'])) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Pick a period of one year or less.']);
        }

        $this->outsourced->expire($business); // food past its last day belongs here first

        return response()->json($this->waste->list($business, $filters));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            return response()->json(['error' => 'Business not found'], 404);
        }

        $tz    = $request->validate(['tz' => ['nullable', 'string', 'max:64']])['tz'] ?? null;
        $entry = $this->waste->show($business, $id, $tz);

        return $entry ? response()->json(['data' => $entry]) : response()->json(['error' => 'Not found'], 404);
    }
}
