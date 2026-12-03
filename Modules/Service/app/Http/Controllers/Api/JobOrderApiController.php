<?php

namespace Modules\Service\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesOfflineTime;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Models\PosCashier;
use Modules\Service\Models\JobOrder;
use Modules\Service\Models\JobOrderPayment;
use Modules\Service\Models\JobStatus;
use Modules\Service\Models\JobTemplate;
use Modules\Service\Services\JobOrderService;

/**
 * Desktop (electron_app) API for repair / job orders, under /api/v1/pos/jobs.
 *
 * Setup (statuses, job templates) needs the svc_catalog permission; taking
 * jobs in and working them needs svc_requests or pos_checkout (cashiers take
 * jobs in at the POS). The job cost is only shown to people who manage setup.
 */
class JobOrderApiController extends Controller
{
    use ResolvesOfflineTime;
    use ResolvesPosBusinessForApi;

    public function __construct(private readonly JobOrderService $jobs) {}

    // ── Statuses ────────────────────────────────────────────────────────────

    public function statuses(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json([
            'data' => $this->jobs->statuses($business)->map(fn ($s) => $this->jobs->formatStatus($s))->values(),
        ]);
    }

    public function storeStatus(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'svc_catalog');

        $status = $this->jobs->saveStatus($business, $this->validateStatus($request));

        return response()->json(['message' => 'Status added.', 'data' => $this->jobs->formatStatus($status)], 201);
    }

    public function updateStatus(Request $request, int $status): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'svc_catalog');

        $model = JobStatus::query()->where('business_id', $business->id)->findOrFail($status);
        $model = $this->jobs->saveStatus($business, $this->validateStatus($request, partial: true), $model);

        return response()->json(['message' => 'Status saved.', 'data' => $this->jobs->formatStatus($model)]);
    }

    public function destroyStatus(Request $request, int $status): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'svc_catalog');

        $model = JobStatus::query()->where('business_id', $business->id)->findOrFail($status);
        $this->jobs->deleteStatus($business, $model);

        return response()->json(['message' => 'Status deleted.']);
    }

    public function reorderStatuses(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'svc_catalog');

        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer', 'min:1']]);
        $this->jobs->reorderStatuses($business, $data['ids']);

        return response()->json([
            'message' => 'Order saved.',
            'data'    => $this->jobs->statuses($business)->map(fn ($s) => $this->jobs->formatStatus($s))->values(),
        ]);
    }

    private function validateStatus(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name'         => [$req, 'string', 'max:60'],
            'color'        => ['sometimes', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'sort_order'   => ['sometimes', 'integer', 'min:0'],
            'is_initial'   => ['sometimes', 'boolean'],
            'can_issue'    => ['sometimes', 'boolean'],
            'is_closed'    => ['sometimes', 'boolean'],
            'is_cancelled' => ['sometimes', 'boolean'],
            'is_active'    => ['sometimes', 'boolean'],
        ]);
    }

    // ── Templates ───────────────────────────────────────────────────────────

    public function templates(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $showCost = $this->canSeeCost($request, $business);

        return response()->json([
            'data' => $this->jobs->templates($business, $request->boolean('active'))
                ->map(fn ($t) => $this->jobs->formatTemplate($t, $showCost))->values(),
        ]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'svc_catalog');

        $template = $this->jobs->saveTemplate($business, $this->validateTemplate($request));

        return response()->json(['message' => 'Job type added.', 'data' => $this->jobs->formatTemplate($template)], 201);
    }

    public function updateTemplate(Request $request, int $template): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'svc_catalog');

        $model = JobTemplate::query()->where('business_id', $business->id)->findOrFail($template);
        $model = $this->jobs->saveTemplate($business, $this->validateTemplate($request, partial: true), $model);

        return response()->json(['message' => 'Job type saved.', 'data' => $this->jobs->formatTemplate($model)]);
    }

    public function destroyTemplate(Request $request, int $template): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'svc_catalog');

        $model = JobTemplate::query()->where('business_id', $business->id)->findOrFail($template);
        $this->jobs->deleteTemplate($business, $model);

        return response()->json(['message' => 'Job type deleted.']);
    }

    private function validateTemplate(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name'              => [$req, 'string', 'max:150'],
            'description'       => ['sometimes', 'nullable', 'string', 'max:2000'],
            'fields'            => ['sometimes', 'nullable', 'array', 'max:40'],
            'fields.*.key'      => ['nullable', 'string', 'max:100'],
            'fields.*.label'    => ['nullable', 'string', 'max:255'],
            'fields.*.type'     => ['nullable', 'string', 'in:text,textarea,select,number,date,checkbox,radio'],
            'fields.*.options'  => ['nullable'],
            'fields.*.required' => ['nullable', 'boolean'],
            'fields.*.print'    => ['nullable', 'boolean'],
            'estimate_min'      => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'estimate_max'      => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'advance_type'      => ['sometimes', 'string', 'in:none,fixed,percent'],
            'advance_value'     => ['sometimes', 'numeric', 'min:0'],
            'default_cost'      => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'default_price'     => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'initial_status_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'issue_status_id'   => ['sometimes', 'nullable', 'integer', 'min:1'],
            'warranty_days'     => ['sometimes', 'nullable', 'integer', 'min:0', 'max:36500'],
            'sort_order'        => ['sometimes', 'integer', 'min:0'],
            'is_active'         => ['sometimes', 'boolean'],
        ]);
    }

    // ── Jobs ────────────────────────────────────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessJobAccess($request, $business);
        $showCost = $this->canSeeCost($request, $business);

        $filters = $request->validate([
            'q'           => ['nullable', 'string', 'max:120'],
            'status'      => ['nullable', 'string', 'max:20'],
            'template_id' => ['nullable', 'integer', 'min:1'],
            'page'        => ['nullable', 'integer', 'min:1'],
            'per_page'    => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $result = $this->jobs->list($business, $filters);

        return response()->json([
            'data'   => $result['rows']->map(fn ($j) => $this->jobs->formatJob($j, $showCost))->values(),
            'meta'   => ['total' => $result['total'], 'page' => $result['page'], 'last_page' => $result['last_page']],
            'counts' => $result['counts'],
            'can_see_cost' => $showCost,
        ]);
    }

    public function show(Request $request, int $job): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessJobAccess($request, $business);

        $showCost = $this->canSeeCost($request, $business);

        return response()->json([
            'data'         => $this->jobs->formatJob($this->jobs->find($business, $job), $showCost, detail: true),
            'can_see_cost' => $showCost,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessJobAccess($request, $business);

        $data = $request->validate(array_merge($this->jobRules(), [
            'advance_amount' => ['nullable', 'numeric', 'min:0'],
            'advance_method' => ['nullable', 'string', 'in:cash,card'],
            // Desktop offline mode: the ticket number printed while offline, and when it happened
            'offline_ref'    => ['nullable', 'string', 'max:40'],
            'occurred_at'    => ['nullable', 'date'],
        ]));
        if (! $this->canSeeCost($request, $business)) {
            unset($data['cost_amount']);
        }

        $job = $this->jobs->create($business, $this->actingUser($request, $business), $data, $this->offlineOccurredAt($request), $this->branchId($request));

        return response()->json([
            'message' => "Job {$job->job_number} created.",
            'data'    => $this->jobs->formatJob($job, $this->canSeeCost($request, $business), detail: true),
        ], 201);
    }

    public function update(Request $request, int $job): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessJobAccess($request, $business);

        $data = $request->validate(array_merge($this->jobRules(partial: true), [
            // The bill: the whole list each time, matched on uid
            'lines'                    => ['sometimes', 'array', 'max:100'],
            'lines.*.uid'              => ['required', 'string', 'max:64'],
            'lines.*.line_type'        => ['required', 'string', 'in:job_type,product,manual'],
            'lines.*.job_template_id'  => ['nullable', 'integer', 'min:1'],
            'lines.*.product_id'       => ['nullable', 'required_if:lines.*.line_type,product', 'integer', 'min:1'],
            'lines.*.description'      => ['nullable', 'string', 'max:255'],
            'lines.*.quantity'         => ['required', 'numeric', 'min:0.001', 'max:100000'],
            'lines.*.unit_price'       => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.is_free'          => ['nullable', 'boolean'],
            'lines.*.unit_cost'        => ['nullable', 'numeric', 'min:0'],
            'lines.*.warranty'         => ['nullable', 'string', 'max:120'],
            'lines.*.take_stock_now'   => ['nullable', 'boolean'],
        ]));
        if (! $this->canSeeCost($request, $business)) {
            unset($data['cost_amount']);
            foreach ($data['lines'] ?? [] as $i => $line) {
                unset($data['lines'][$i]['unit_cost']);
            }
        }

        $model = JobOrder::query()->where('business_id', $business->id)->findOrFail($job);
        $model = $this->jobs->update($business, $model, $data);

        return response()->json([
            'message' => 'Job saved.',
            'data'    => $this->jobs->formatJob($model, $this->canSeeCost($request, $business), detail: true),
        ]);
    }

    public function changeStatus(Request $request, int $job): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessJobAccess($request, $business);

        $data = $request->validate([
            'job_status_id'  => ['required', 'integer', 'min:1'],
            'note'           => ['nullable', 'string', 'max:500'],
            'refund_advance' => ['nullable', 'boolean'],
            'refund_method'  => ['nullable', 'string', 'in:cash,card'],
            'occurred_at'    => ['nullable', 'date'],
        ]);

        $model = JobOrder::query()->where('business_id', $business->id)->findOrFail($job);
        $model = $this->jobs->changeStatus(
            $business,
            $model,
            $this->actingUser($request, $business),
            (int) $data['job_status_id'],
            $data['note'] ?? null,
            (bool) ($data['refund_advance'] ?? false),
            $data['refund_method'] ?? 'cash',
            $this->offlineOccurredAt($request),
        );

        return response()->json([
            'message' => "Job {$model->job_number} is now {$model->status?->name}.",
            'data'    => $this->jobs->formatJob($model, $this->canSeeCost($request, $business), detail: true),
        ]);
    }

    public function addPayment(Request $request, int $job): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessJobAccess($request, $business);

        $data = $request->validate([
            'type'           => ['required', 'string', 'in:advance,refund'],
            'amount'         => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['nullable', 'string', 'in:cash,card'],
            'note'           => ['nullable', 'string', 'max:255'],
            'occurred_at'    => ['nullable', 'date'],
        ]);

        $model = JobOrder::query()->where('business_id', $business->id)->findOrFail($job);
        $model = $this->jobs->addPayment(
            $business,
            $model,
            $this->actingUser($request, $business),
            $data['type'] === 'refund' ? JobOrderPayment::TYPE_REFUND : JobOrderPayment::TYPE_ADVANCE,
            (float) $data['amount'],
            $data['payment_method'] ?? 'cash',
            $data['note'] ?? null,
            $this->offlineOccurredAt($request),
        );

        return response()->json([
            'message' => $data['type'] === 'refund' ? 'Advance refunded.' : 'Advance received.',
            'data'    => $this->jobs->formatJob($model, $this->canSeeCost($request, $business), detail: true),
        ], 201);
    }

    private function jobRules(bool $partial = false): array
    {
        return [
            'job_template_id'      => ['sometimes', 'nullable', 'integer', 'min:1'],
            'pos_customer_id'      => ['sometimes', 'nullable', 'integer', 'min:1'],
            'customer_name'        => ['sometimes', 'nullable', 'string', 'max:150'],
            'customer_phone'       => ['sometimes', 'nullable', 'string', 'max:40'],
            'customer_email'       => ['sometimes', 'nullable', 'email', 'max:191'],
            'title'                => [$partial ? 'sometimes' : 'nullable', 'string', 'max:191'],
            'field_values'         => ['sometimes', 'nullable', 'array', 'max:40'],
            'field_values.*.key'   => ['nullable', 'string', 'max:100'],
            'field_values.*.label' => ['nullable', 'string', 'max:255'],
            'field_values.*.type'  => ['nullable', 'string', 'max:20'],
            'field_values.*.value' => ['nullable'],
            'field_values.*.print' => ['nullable', 'boolean'],
            'problem'              => ['sometimes', 'nullable', 'string', 'max:5000'],
            'remark'               => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes'                => ['sometimes', 'nullable', 'string', 'max:5000'],
            'estimate_min'         => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'estimate_max'         => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'cost_amount'          => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'selling_price'        => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'promised_at'          => ['sometimes', 'nullable', 'date'],
            'warranty_days'        => ['sometimes', 'nullable', 'integer', 'min:0', 'max:36500'],
        ];
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    private function abortUnlessJobAccess(Request $request, Business $business): void
    {
        $member = $this->resolveMember($request, $business);
        if ($member === null || $member->hasPermission('svc_requests') || $member->hasPermission('pos_checkout')) {
            return;
        }

        throw new HttpResponseException(response()->json(['message' => 'You do not have permission to perform this action.'], 403));
    }

    /** The job cost (the shop's margin) is for people who manage the job setup. */
    private function canSeeCost(Request $request, Business $business): bool
    {
        if ($request->user() instanceof PosCashier) {
            return false;
        }
        $member = $this->resolveMember($request, $business);

        return $member === null || $member->hasPermission('svc_catalog');
    }

    /** Cashier tokens are not users; their work is recorded under the business owner (same as their sales). */
    private function actingUser(Request $request, Business $business): User
    {
        $user = $request->user();

        return $user instanceof PosCashier ? User::findOrFail($business->user_id) : $user;
    }

    private function branchId(Request $request): ?int
    {
        $raw = $request->input('branch_id') ?? $request->query('branch') ?? $request->header('X-Branch-Id');

        return is_numeric($raw) ? (int) $raw : null;
    }
}
