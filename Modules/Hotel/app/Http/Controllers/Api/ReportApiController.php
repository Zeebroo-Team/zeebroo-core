<?php

namespace Modules\Hotel\Http\Controllers\Api;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Hotel\Http\Controllers\Api\Concerns\FormatsBookings;
use Modules\Hotel\Services\HotelReportService;
use Modules\Pos\Services\SalesReportExportService;
use Modules\Restaurant\Services\RestaurantReportService;
use Symfony\Component\HttpFoundation\Response;

/** Hotel > Reports, as JSON, PDF or CSV. They show the income, so staff need their own permission. */
class ReportApiController extends HotelApiController
{
    use FormatsBookings;

    /** The longest period one report reads. */
    private const MAX_DAYS = 366;

    public function __construct(
        private readonly HotelReportService $reports,
        private readonly SalesReportExportService $exports,
        private readonly RestaurantReportService $restaurant,
    ) {}

    public function show(Request $request, string $report): JsonResponse
    {
        return response()->json(['data' => $this->build($request, $report)[1]]);
    }

    public function download(Request $request, string $report, string $format): Response
    {
        [$business, $data] = $this->build($request, $report);

        return $format === 'pdf' ? $this->exports->pdf($business, $data) : $this->exports->csv($data);
    }

    /** @return array{0: Business, 1: array} */
    private function build(Request $request, string $report): array
    {
        $business = $this->business($request, 'hotel_reports');
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to'   => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'view' => ['nullable', 'string', 'max:20'],
            'tz'   => ['nullable', 'string', 'max:64'],
        ]);
        $today = $this->today($request);
        if ($data['from'] > $today) {
            throw ValidationException::withMessages(['from' => 'Reports show days up to today. See the Calendar for coming bookings.']);
        }
        $to = min($data['to'], $today);
        if (CarbonImmutable::parse($data['from'])->diffInDays(CarbonImmutable::parse($to)) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Pick a period of one year or less.']);
        }
        $tz = $this->restaurant->timezone($business, $data['tz'] ?? null); // the business's own, else the till's

        return [$business, $this->reports->report($business, $report, $data['from'], $to, $data['view'] ?? null, $today, $tz)];
    }
}
