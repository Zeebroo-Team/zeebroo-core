<?php

namespace Modules\Restaurant\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;

trait ResolvesRestaurantBusiness
{
    use ResolvesPosBusinessForApi;

    /**
     * The business a request works on.
     *
     * API (desktop app): the business picked in the app, sent as X-Business-Id,
     * resolved exactly like the POS endpoints, so restaurant data, POS tax rules
     * and sales all land on the same business. A token has no web session, so
     * the navbar's choice would silently be the user's newest business.
     *
     * Web: the business selected in the navbar.
     */
    protected function requireBusiness(Request $request): Business|RedirectResponse|JsonResponse
    {
        if ($request->is('api/*')) {
            return $this->resolveBusinessForApi($request);
        }

        $business = Business::currentForNavbar($request->user());

        if (! $business instanceof Business) {
            return redirect()->route('dashboard')->withErrors(['business' => 'Select a business first.']);
        }

        abort_unless(Business::canAccess($request->user(), $business), 403);

        return $business;
    }
}
