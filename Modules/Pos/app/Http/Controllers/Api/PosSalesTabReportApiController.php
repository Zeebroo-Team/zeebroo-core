<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Services\SalesReportExportService;
use Modules\Pos\Services\SalesTabReportService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sales → Report window (desktop): GET sales/reports/{report} for the preview,
 * /pdf and /csv for the downloads, /record/{id} for one row in full. Reports are listed in SalesTabReportService::REPORTS.
 */
class PosSalesTabReportApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly SalesTabReportService $reports,
        private readonly SalesReportExportService $exports,
    ) {
    }

    public function show(Request $request, string $report): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json(['data' => $this->reports->report($business, $report, $this->filters($request))]);
    }

    public function pdf(Request $request, string $report): Response
    {
        $business = $this->businessOrAbort($request);

        return $this->exports->pdf($business, $this->reports->report($business, $report, $this->filters($request)));
    }

    public function csv(Request $request, string $report): Response
    {
        $business = $this->businessOrAbort($request);

        return $this->exports->csv($this->reports->report($business, $report, $this->filters($request)));
    }

    /** GET sales/reports/{report}/record/{id}: one row's record in full (History: id is the Y-m-d day). */
    public function record(Request $request, string $report, string $id): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $record = $this->reports->record($business, $report, $id, $this->filters($request));
        abort_if($record === null, 404, 'This record was not found. It may have been deleted.');

        return response()->json(['data' => $record]);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from'           => ['nullable', 'date_format:Y-m-d'],
            'to'             => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q'              => ['nullable', 'string', 'max:120'],
            'status'         => ['nullable', 'string', 'max:30', 'regex:/^[a-z_]+$/'],
            'payment_method' => ['nullable', 'string', 'max:30', 'regex:/^[a-z_]+$/'],
            'channel'        => ['nullable', 'in:retail,online'],
            'date_field'     => ['nullable', 'in:issue,due'],
            'validity'       => ['nullable', 'in:valid,expired'],
            'period'         => ['nullable', 'in:weekly,monthly,quarterly,yearly'],
            'reason'         => ['nullable', 'string', 'max:40', 'regex:/^[a-z_]+$/'],
            'due'            => ['nullable', 'in:overdue,soon'],
            'view'           => ['nullable', 'string', 'max:20', 'regex:/^[a-z_]+$/'],
            // Customers window: one customer's report, and the all-customers filters
            'customer_id'    => ['nullable', 'integer', 'min:1'],
            'category'       => ['nullable', 'regex:/^([0-9]+|none)$/'],
            'type'           => ['nullable', 'in:retail,wholesale'],
            'show'           => ['nullable', 'in:buyers,inactive,new,owing'],
        ]);
    }
}
