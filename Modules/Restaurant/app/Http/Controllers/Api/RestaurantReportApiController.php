<?php

namespace Modules\Restaurant\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Services\SalesReportExportService;
use Modules\Restaurant\Http\Controllers\Concerns\ResolvesRestaurantBusiness;
use Modules\Restaurant\Services\RestaurantReportService;
use Symfony\Component\HttpFoundation\Response;

/** Restaurant > Reports (desktop): one report as JSON, PDF or CSV, and the food cost limit. */
class RestaurantReportApiController extends Controller
{
    use ResolvesRestaurantBusiness;

    /** The longest period one report reads. */
    private const MAX_DAYS = 366;

    public function __construct(
        private readonly RestaurantReportService $reports,
        private readonly SalesReportExportService $exports,
    ) {}

    public function show(Request $request, string $report): JsonResponse
    {
        return response()->json(['data' => $this->build($request, $report)[1]]);
    }

    public function pdf(Request $request, string $report): Response
    {
        return $this->exports->pdf(...$this->build($request, $report));
    }

    public function csv(Request $request, string $report): Response
    {
        return $this->exports->csv($this->build($request, $report)[1]);
    }

    public function saveTarget(Request $request): JsonResponse
    {
        $business = $this->allowedBusiness($request);
        $target   = $request->validate(['target' => ['required', 'numeric', 'min:1', 'max:100']])['target'];

        return response()->json(['data' => ['target' => $this->reports->saveTarget($business, (float) $target)]]);
    }

    /** @return array{0: Business, 1: array} */
    private function build(Request $request, string $report): array
    {
        $business = $this->allowedBusiness($request);
        $filters  = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to'   => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'type' => ['nullable', 'in:dine_in,takeaway,delivery,room_service'],
            'view' => ['nullable', 'string', 'max:20', 'regex:/^[a-z_]+$/'],
            'tz'   => ['nullable', 'string', 'max:64'],
        ]);

        if (CarbonImmutable::parse($filters['from'])->diffInDays(CarbonImmutable::parse($filters['to'])) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Pick a period of one year or less.']);
        }

        return [$business, $this->reports->report($business, $report, $filters)];
    }

    /** Reports show profit, so staff need their own permission for them. */
    private function allowedBusiness(Request $request): Business
    {
        $business = $this->requireBusiness($request);
        if (! $business instanceof Business) {
            throw new HttpResponseException(response()->json(['error' => 'Business not found'], 404));
        }
        $this->abortUnlessPerm($request, $business, 'rst_reports');

        return $business;
    }
}
