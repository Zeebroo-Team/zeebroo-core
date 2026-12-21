<?php

namespace Modules\Restaurant\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restaurant API: staff need at least one of the listed permissions.
 *
 * Owners, admins and cashier logins always pass, like everywhere else in the
 * POS API (see ResolvesPosBusinessForApi::resolveMember).
 */
class RequireRestaurantPermission
{
    use ResolvesPosBusinessForApi;

    public function handle(Request $request, Closure $next, string ...$keys): Response
    {
        $business = $this->resolveBusinessForApi($request);
        if ($business instanceof JsonResponse) {
            return $next($request); // the controller answers this the way it always did
        }

        $member = $this->resolveMember($request, $business);
        if ($member === null) {
            return $next($request);
        }

        foreach ($keys as $key) {
            if ($member->hasPermission($key)) {
                return $next($request);
            }
        }

        return response()->json(['message' => 'You do not have permission to perform this action.'], 403);
    }
}
