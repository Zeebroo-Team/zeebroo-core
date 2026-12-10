<?php

namespace Modules\CRM\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\CRM\Services\CrmExternalApiService;
use Modules\Developers\Models\ApiKey;

/**
 * Signs in another system with a business API key (Developers -> API keys, or CRM -> Website
 * & API). The key goes in "Authorization: Bearer sk_live_..." or an "X-Api-Key" header. Use as
 * AuthenticateCrmApiKey::class.':crm.leads.read' to also require a scope; a key with no scopes
 * may do everything. The business is put on the request as the "crm_api_business" attribute.
 *
 * Errors are 401 / 403 JSON - never 5xx, so a caller can tell a bad key from an outage.
 */
class AuthenticateCrmApiKey
{
    public function handle(Request $request, Closure $next, ?string $scope = null)
    {
        $token = $request->bearerToken() ?: $request->header('X-Api-Key');
        if (! is_string($token) || $token === '') {
            return $this->deny('Send your API key in the Authorization header: "Bearer sk_live_...".', 'missing_api_key', 401);
        }

        $key = ApiKey::query()->where('token_hash', hash('sha256', trim($token)))->first();
        if ($key === null) {
            return $this->deny('This API key is not valid.', 'invalid_api_key', 401);
        }
        if (! $key->is_active) {
            return $this->deny('This API key is turned off.', 'api_key_disabled', 401);
        }
        if ($key->isExpired()) {
            return $this->deny('This API key has expired.', 'api_key_expired', 401);
        }

        $scopes = array_values(array_filter((array) ($key->permissions ?? [])));
        if ($scope !== null && $scopes !== [] && ! in_array('*', $scopes, true) && ! in_array($scope, $scopes, true)) {
            $label = CrmExternalApiService::SCOPES[$scope] ?? $scope;

            return $this->deny('This API key may not do this. It needs the "' . $scope . '" scope (' . $label . ').', 'missing_scope', 403);
        }

        $business = Business::find($key->business_id);
        if (! $business instanceof Business) {
            return $this->deny('The business of this API key no longer exists.', 'invalid_api_key', 401);
        }
        if (! in_array('crm', $business->effectiveFeatureKeys(), true)) {
            return $this->deny('CRM is not included in this business\'s current plan.', 'feature_not_in_plan', 403);
        }

        // Once a minute is enough to show "last used" without a write on every call
        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $request->attributes->set('crm_api_business', $business);
        $request->attributes->set('crm_api_key', $key);

        return $next($request);
    }

    private function deny(string $message, string $code, int $status): JsonResponse
    {
        return new JsonResponse(['success' => false, 'message' => $message, 'code' => $code], $status);
    }
}
