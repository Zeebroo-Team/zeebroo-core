<?php

namespace Modules\CRM\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\CRM\Models\Lead;
use Modules\CRM\Services\CrmExternalApiService;

/**
 * The CRM for other systems, signed in with a business API key (AuthenticateCrmApiKey):
 * list pipelines / stages / forms, create leads, read them and move their status.
 * Every answer is { success, data, message? }; errors are { success: false, message, errors? }.
 */
class CrmExternalLeadApiController extends Controller
{
    public function __construct(
        private readonly CrmExternalApiService $api,
    ) {}

    /** Pipelines with stages and forms, plus the statuses, lost reasons and sources the API takes. */
    public function pipelines(Request $request): JsonResponse
    {
        $business = $this->business($request);

        return response()->json(['success' => true, 'data' => [
            'pipelines'    => $this->api->pipelines($business),
            'statuses'     => $this->api->statuses(),
            'lost_reasons' => $this->api->lostReasons($business),
            'sources'      => $this->api->sources(),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $page = $this->api->listLeads($this->business($request), $request->query());

        return response()->json([
            'success' => true,
            'data'    => collect($page->items())->map(fn (Lead $l) => $this->api->presentLead($l))->all(),
            'meta'    => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'per_page'     => $page->perPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        ['result' => $result, 'existing' => $existing] = $this->api->createLead($this->business($request), $request->all());

        $message = $existing ? 'A lead with this external_id already exists - returned it unchanged.' : $result->message();

        return response()->json([
            'success' => true,
            'message' => $message,
            'data'    => $this->api->presentLead($result->lead->fresh()),
            'intake'  => [
                'created'          => $result->created,
                'existing'         => $existing,
                'duplicate'        => ! $existing && $result->isDuplicate(),
                'routed_to_intake' => $result->routedToIntake,
            ],
        ], $result->created ? 201 : 200);
    }

    public function show(Request $request, int $lead): JsonResponse
    {
        $model = $this->leadOr404($request, $lead);

        return response()->json(['success' => true, 'data' => $this->api->presentLead($model) + [
            'status_history' => $this->api->statusHistory($model),
        ]]);
    }

    public function update(Request $request, int $lead): JsonResponse
    {
        $model = $this->api->updateLead($this->leadOr404($request, $lead), $request->all());

        return response()->json(['success' => true, 'message' => 'Lead updated.', 'data' => $this->api->presentLead($model)]);
    }

    public function status(Request $request, int $lead): JsonResponse
    {
        $model = $this->api->changeStatus($this->leadOr404($request, $lead), $request->all());
        $model = $model->fresh(['stage', 'project', 'customFieldValues']);

        return response()->json([
            'success' => true,
            'message' => 'Lead is now "' . ($model->stage?->name ?? 'Unstaged') . '".',
            'data'    => $this->api->presentLead($model),
        ]);
    }

    private function business(Request $request): Business
    {
        return $request->attributes->get('crm_api_business');
    }

    // The same three calls addressed by the caller's own id (leads/external/{externalId})
    public function showExternal(Request $request, string $externalId): JsonResponse
    {
        return $this->show($request, $this->idOfExternal($request, $externalId));
    }

    public function updateExternal(Request $request, string $externalId): JsonResponse
    {
        return $this->update($request, $this->idOfExternal($request, $externalId));
    }

    public function statusExternal(Request $request, string $externalId): JsonResponse
    {
        return $this->status($request, $this->idOfExternal($request, $externalId));
    }

    private function idOfExternal(Request $request, string $externalId): int
    {
        $lead = $this->api->findByExternalId($this->business($request), $externalId);
        if ($lead === null) {
            abort(response()->json(['success' => false, 'message' => 'No lead with this external_id.', 'code' => 'lead_not_found'], 404));
        }

        return (int) $lead->id;
    }

    private function leadOr404(Request $request, int $leadId): Lead
    {
        $lead = $this->api->findLead($this->business($request), $leadId);
        if ($lead === null) {
            abort(response()->json(['success' => false, 'message' => 'No lead with this id.', 'code' => 'lead_not_found'], 404));
        }

        return $lead;
    }
}
