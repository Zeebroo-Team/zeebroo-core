<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Modules\Business\Models\Business;
use Modules\Payment\Services\SubscriptionSummaryService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locks the web workspace once the current business's subscription payment
 * has passed its due_at deadline, or the subscription has fully ended —
 * mirrors Modules\Pos\Http\Middleware\EnsureSubscriptionSettled, which
 * already does this for the desktop app's API. Billing, auth, and
 * business/account-switching routes stay reachable so the business can
 * actually resolve the overdue payment.
 */
final class EnsureWebSubscriptionSettled
{
    private const EXEMPT_ROUTE_PREFIXES = [
        'payment.',
        'plan.',
        'business.platform-choice',
        'business.get-started.',
        'business.select',
        'account.select',
    ];

    private const EXEMPT_ROUTE_NAMES = [
        'login',
        'logout',
        'privacy-policy',
        'terms-of-service',
        // Deleting the account must work even with an unpaid subscription (Google Play requirement).
        'account-deletion',
        'account-deletion.request',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || $this->isExempt($request)) {
            return $next($request);
        }

        // Platform admins are never asked to pick a plan or pay. While an admin
        // impersonates someone, the request user is that person, so they are
        // still checked as usual.
        if ($user->hasRole('admin')) {
            return $next($request);
        }

        $business = Business::currentForNavbar($user);
        if ($business === null) {
            return $next($request);
        }

        // No package at all - lock until the owner picks one.
        if ($business->needsPackage()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'message' => 'Your business does not have a plan yet. Choose a plan to start using Zeebroo.',
                    'code' => 'package_required',
                ], 402);
            }

            return redirect()->route('plan.choose');
        }

        // Free trial ran out — lock until the owner picks a real plan.
        if ($business->trialHasExpired()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'message' => 'Your free trial has ended. Choose a plan to continue using Zeebroo.',
                    'code' => 'trial_expired',
                ], 402);
            }

            return redirect()->route('plan.choose');
        }

        if ($business->isOnTrial() && ! $request->ajax() && ! $request->wantsJson()) {
            View::share('trialBanner', [
                'days_left' => $business->trialDaysLeft(),
                'ends_at' => $business->trial_ends_at,
                'is_owner' => (int) $business->user_id === (int) $user->id,
            ]);
        }

        $overdue = $business->overdueSubscriptionPayment();
        $ended = ! $overdue && $business->subscriptionHasEnded();

        if (! $overdue && ! $ended) {
            // Still inside the grace period — let the request through, but hand
            // the layout what it needs for its "pay before …" warning bar.
            if (! $request->ajax() && ! $request->wantsJson()) {
                $due = $business->dueSubscriptionPayment();
                View::share('subscriptionDue', $due ? app(SubscriptionSummaryService::class)->formatDue($due, $user) : null);
            }

            return $next($request);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'message' => $ended
                    ? 'Your subscription has ended. Renew it to continue using Zeebroo.'
                    : 'Your subscription payment is overdue. Please settle it to continue using Zeebroo.',
                'code' => $ended ? 'subscription_ended' : 'subscription_payment_overdue',
            ], 402);
        }

        return redirect()->route('business.get-started.billing')->with(
            'status',
            $ended
                ? 'Your subscription has ended. Renew it below to regain access.'
                : 'Your subscription payment is overdue. Complete payment below to regain access.'
        );
    }

    private function isExempt(Request $request): bool
    {
        $name = $request->route()?->getName();
        if (! is_string($name) || $name === '') {
            return false;
        }

        if (in_array($name, self::EXEMPT_ROUTE_NAMES, true)) {
            return true;
        }

        foreach (self::EXEMPT_ROUTE_PREFIXES as $prefix) {
            if ($name === $prefix || str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
