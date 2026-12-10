<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Business\Models\Business;
use Modules\CRM\Models\Project;
use Modules\CRM\Policies\LeadPolicy;
use Modules\CRM\Services\CrmAccess;
use Modules\CRM\Services\CrmExternalApiService;
use Modules\CRM\Services\CrmPermissionService;
use Modules\Developers\Models\ApiKey;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;

/**
 * CRM -> Website & API window in the desktop app: the business's pipelines and forms with the
 * field keys a website sends, the endpoints, and the API keys other systems sign in with.
 * Keys are made and revoked by CRM admins only; the token is shown once.
 */
class PosCrmWebsiteApiController extends Controller
{
    use ResolvesPosBusinessForApi;

    public function __construct(
        private readonly CrmExternalApiService $api,
        private readonly CrmPermissionService $permissions,
        private readonly LeadPolicy $policy,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $business = $this->businessOrAbort($request);
        $access   = $this->access($request, $business);
        if (! $access->can('forms_view')) {
            $this->deny();
        }

        $visible = Project::query()->where('business_id', $business->id)->get()
            ->filter(fn (Project $p) => $this->policy->canViewProject($access, $p))
            ->pluck('id');

        return response()->json(['data' => [
            'api_base'        => url('/api/v1/crm'),
            'public_base'     => url('/api/v1/public/crm'),
            'pipelines'       => $this->api->pipelines($business, $visible),
            'statuses'        => $this->api->statuses(),
            'lost_reasons'    => $this->api->lostReasons($business),
            'sources'         => $this->api->sources(),
            'scopes'          => collect(CrmExternalApiService::SCOPES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'can_manage_keys' => $access->isAdmin,
        ]]);
    }

    public function keys(Request $request): JsonResponse
    {
        $business = $this->adminBusiness($request);

        $keys = ApiKey::query()->where('business_id', $business->id)->orderByDesc('created_at')->get()
            ->filter(fn (ApiKey $k) => $this->worksForCrm($k))
            ->map(fn (ApiKey $k) => $this->presentKey($k))
            ->values();

        return response()->json(['data' => $keys]);
    }

    public function storeKey(Request $request): JsonResponse
    {
        $business = $this->adminBusiness($request);

        $valid = $request->validate([
            'name'       => ['required', 'string', 'max:100'],
            'scopes'     => ['required', 'array', 'min:1'],
            'scopes.*'   => ['string', Rule::in(array_keys(CrmExternalApiService::SCOPES))],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        ['token' => $token, 'hash' => $hash, 'prefix' => $prefix] = ApiKey::generateToken();

        $key = ApiKey::create([
            'business_id'  => $business->id,
            'name'         => $valid['name'],
            'token_hash'   => $hash,
            'token_prefix' => $prefix,
            'permissions'  => array_values(array_unique($valid['scopes'])),
            'expires_at'   => $valid['expires_at'] ?? null,
            'is_active'    => true,
        ]);

        return response()->json([
            'data'    => $this->presentKey($key),
            'token'   => $token, // shown once - only its hash is stored
            'message' => 'API key created. Copy it now - it is not shown again.',
        ], 201);
    }

    public function toggleKey(Request $request, int $keyId): JsonResponse
    {
        $key = $this->crmKey($request, $keyId);
        $key->update(['is_active' => ! $key->is_active]);

        return response()->json(['data' => $this->presentKey($key->fresh()), 'message' => $key->is_active ? 'API key turned on.' : 'API key turned off.']);
    }

    public function destroyKey(Request $request, int $keyId): JsonResponse
    {
        $this->crmKey($request, $keyId)->delete();

        return response()->json(['message' => 'API key revoked. Systems using it can no longer sign in.']);
    }

    private function crmKey(Request $request, int $keyId): ApiKey
    {
        $business = $this->adminBusiness($request);
        $key = ApiKey::query()->where('business_id', $business->id)->find($keyId);
        if ($key === null || ! $this->worksForCrm($key)) {
            abort(404);
        }

        return $key;
    }

    /** Keys with no scopes may do everything, so they work for the CRM too. */
    private function worksForCrm(ApiKey $key): bool
    {
        $scopes = array_values(array_filter((array) ($key->permissions ?? [])));

        return $scopes === [] || in_array('*', $scopes, true) || array_intersect($scopes, array_keys(CrmExternalApiService::SCOPES)) !== [];
    }

    private function presentKey(ApiKey $k): array
    {
        $scopes = array_values(array_filter((array) ($k->permissions ?? [])));

        return [
            'id'           => $k->id,
            'name'         => $k->name,
            'token_prefix' => $k->token_prefix,
            'scopes'       => $scopes,
            'full_access'  => $scopes === [] || in_array('*', $scopes, true),
            'is_active'    => (bool) $k->is_active,
            'is_expired'   => $k->isExpired(),
            'expires_at'   => $k->expires_at?->toDateString(),
            'last_used_at' => $k->last_used_at?->toDateTimeString(),
            'created_at'   => $k->created_at?->toDateTimeString(),
        ];
    }

    private function adminBusiness(Request $request): Business
    {
        $business = $this->businessOrAbort($request);
        if (! $this->access($request, $business)->isAdmin) {
            $this->deny('Only a CRM admin can manage API keys.');
        }

        return $business;
    }

    private function access(Request $request, Business $business): CrmAccess
    {
        return $this->permissions->accessFor($business, $request->user());
    }

    private function deny(string $message = 'You do not have permission to perform this action.'): never
    {
        throw new HttpResponseException(response()->json(['message' => $message], 403));
    }
}
