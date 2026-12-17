<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesOfflineTime;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Modules\Pos\Models\PosCashier;
use Modules\Pos\Services\PosInstallmentService;

/**
 * Installment sales (desktop POS → Installments, Sales → Installments).
 *
 * GET  /installments                       plans (q, status: due|overdue|active|completed|cancelled|all) + counts + summary
 * GET  /installments/{plan}                one plan with its schedule, payments and customer details
 * POST /installments                       sell a product on a plan (down payment taken now)
 * POST /installments/{plan}/payments       take a payment (any amount up to the balance)
 * GET  /installments/offline               recent plans in full, for the desktop's offline copy
 *
 * Both writes take `client_uuid` (a retry never saves twice) and, when the
 * desktop queued them while offline, `occurred_at` (when it really happened).
 *
 * Logic lives in PosInstallmentService.
 */
class PosInstallmentApiController extends Controller
{
    use ResolvesOfflineTime;
    use ResolvesPosBusinessForApi;

    public function __construct(private readonly PosInstallmentService $service) {}

    /** The desktop's offline copy: plans with their schedules and payments. */
    public function offline(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json([
            'data' => $this->service->offlineSnapshot($business),
            'today' => now()->toDateString(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:due,overdue,active,completed,cancelled,all'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            // Sales → Installments date bar (date of the plan's sale)
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $dates = array_intersect_key($validated, array_flip(['date_from', 'date_to']));

        $page = $this->service->list($business, $validated);

        return response()->json([
            'data' => collect($page->items())->map(fn ($p) => $this->service->present($p, full: false))->all(),
            'meta' => [
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
            'counts' => $this->service->counts($business, $dates),
            'summary' => $this->service->summary($business, $dates),
        ]);
    }

    public function show(Request $request, int $plan): JsonResponse
    {
        $business = $this->businessOrAbort($request);

        return response()->json(['data' => $this->service->present($this->service->find($business, $plan))]);
    }

    public function store(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'pos_checkout');

        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'installments' => ['required', 'integer', 'min:1', 'max:600'],
            'pos_customer_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['nullable', 'string', 'in:cash,card'],
            'amount_tendered' => ['nullable', 'numeric', 'min:0'],
            'expected_price' => ['nullable', 'numeric', 'min:0'],
            'customer_details' => ['nullable', 'array'],
            'customer_details.sections' => ['nullable', 'array', 'max:30'],
            'customer_details.sections.*.id' => ['nullable', 'string', 'max:40'],
            'customer_details.sections.*.entries' => ['nullable', 'array', 'max:10'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'pos_counter_id' => ['nullable', 'integer', 'min:1'],
            'client_uuid' => ['nullable', 'uuid'],
            // Desktop offline mode: the number printed on the agreement, and when it was sold
            'offline_ref' => ['nullable', 'string', 'max:40'],
            'occurred_at' => ['nullable', 'date'],
        ], [
            'pos_customer_id.required' => 'Pick the customer who buys on installments.',
        ]);
        $occurredAt = $this->offlineOccurredAt($request);

        // Answers are free-form (field key → value); the service checks them against the form
        $validated['customer_details'] = $request->input('customer_details');
        $validated['branch_id'] ??= $this->branchId($request);

        try {
            $plan = $this->service->sell($business, $this->saleUser($request, $business), $validated, $occurredAt);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first() ?: 'Could not complete the installment sale.', 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'message' => "Installment plan {$plan->plan_number} created (sale {$plan->sale?->sale_number}).",
            'data' => $this->service->present($plan),
        ], 201);
    }

    public function pay(Request $request, int $plan): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $this->abortUnlessPerm($request, $business, 'pos_checkout');

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_method' => ['nullable', 'string', 'in:cash,card'],
            'amount_tendered' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'client_uuid' => ['nullable', 'uuid'],
            'occurred_at' => ['nullable', 'date'],
        ]);
        $occurredAt = $this->offlineOccurredAt($request);

        try {
            $result = $this->service->pay(
                $business,
                $this->service->find($business, $plan),
                $this->saleUser($request, $business),
                (float) $validated['amount'],
                $validated['payment_method'] ?? 'cash',
                isset($validated['amount_tendered']) ? (float) $validated['amount_tendered'] : null,
                $validated['notes'] ?? null,
                $validated['client_uuid'] ?? null,
                $occurredAt,
            );
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first() ?: 'Could not record the payment.', 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'message' => 'Payment of '.number_format((float) $result['payment']->amount, 2).' received.',
            'data' => $this->service->present($result['plan']),
            'payment' => $this->service->presentPayment($result['payment']->loadMissing('user:id,name')),
        ], 201);
    }

    /** PosCashier tokens are not User instances: book under the business owner (same as checkout). */
    private function saleUser(Request $request, Business $business): User
    {
        $user = $request->user();

        return $user instanceof PosCashier ? User::findOrFail($business->user_id) : $user;
    }

    private function branchId(Request $request): ?int
    {
        $id = $request->query('branch') ?? $request->header('X-Branch-Id');

        return is_numeric($id) ? (int) $id : null;
    }
}
