<?php

namespace Modules\Pos\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pos\Http\Controllers\Api\Concerns\ResolvesPosBusinessForApi;

/**
 * Blocks Pos API access once a business's subscription payment has passed its
 * `due_at` deadline (see Payment::gracePeriodDaysFor()). Routes the desktop app
 * needs even while locked — auth/me, billing endpoints, business switching,
 * notifications — are exempted via ->withoutMiddleware() in routes/api.php.
 */
class EnsureSubscriptionSettled
{
    use ResolvesPosBusinessForApi;

    public function handle(Request $request, Closure $next)
    {
        // Platform admins are never asked to pick a plan or pay.
        $requester = $request->user();
        if ($requester instanceof User && $requester->hasRole('admin')) {
            return $next($request);
        }

        $business = $this->resolveBusinessForApi($request);
        if ($business instanceof JsonResponse) {
            // Let the real controller report its own business-resolution error.
            return $next($request);
        }

        // No package yet - locked until the owner picks one (same picker as an expired trial).
        if ($business->needsPackage()) {
            $requester = $request->user();

            return response()->json([
                'message' => 'Your business does not have a plan yet. Choose a plan to start using Zeebroo POS.',
                'code' => 'package_required',
                'can_change_plan' => $requester instanceof User && (int) $business->user_id === (int) $requester->id,
            ], 402);
        }

        if ($business->trialHasExpired()) {
            $requester = $request->user();

            return response()->json([
                'message' => 'Your free trial has ended. Choose a plan to continue using Zeebroo POS.',
                'code' => 'trial_expired',
                'trial_ended_at' => $business->trial_ends_at?->toIso8601String(),
                'can_change_plan' => $requester instanceof User && (int) $business->user_id === (int) $requester->id,
            ], 402);
        }

        $overdue = $business->overdueSubscriptionPayment();
        if ($overdue) {
            $requester = $request->user();
            $canPay = $requester instanceof User && (int) $overdue->user_id === (int) $requester->id;

            return response()->json([
                'message' => 'Your subscription payment is overdue. Please settle it to continue using Zeebroo POS.',
                'code' => 'subscription_payment_overdue',
                'payment_id' => $overdue->id,
                'due_at' => $overdue->due_at?->toIso8601String(),
                'can_pay' => $canPay,
            ], 402);
        }

        if ($business->subscriptionHasEnded()) {
            return response()->json([
                'message' => 'Your subscription has ended. Renew it to continue using Zeebroo POS.',
                'code' => 'subscription_ended',
            ], 402);
        }

        return $next($request);
    }
}
