<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Services\FinanceFlowService;
use Modules\Pos\Services\FinanceOverviewService;

class PosFinanceFlowApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    /** Finance → Financial Flow Chart. Logic lives in FinanceFlowService. */
    public function index(Request $request, FinanceFlowService $flow): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $member   = $this->resolveMember($request, $business);

        // Income figures follow the Sales Reports permission, like the Overview tab
        $withSales = $member === null || $member->hasPermission('fin_btn_sales');

        return response()->json($flow->build($business, $withSales));
    }

    /** Finance → Overview tab. Logic lives in FinanceOverviewService. */
    public function overview(Request $request, FinanceOverviewService $overview): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $member   = $this->resolveMember($request, $business);

        // Sales figures follow the Sales Reports permission
        $withSales = $member === null || $member->hasPermission('fin_btn_sales');

        return response()->json($overview->build($business, $withSales));
    }
}
