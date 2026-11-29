<?php

namespace Modules\Auth\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Business\Models\Business;
use Modules\Payment\Exceptions\SubscriptionActionException;
use Modules\Payment\Services\SubscriptionCancellationService;

/**
 * Self-service account deletion requests - the mobile app's Profile > Delete account and
 * the public /account-deletion page (Google Play requires both for apps with sign-up).
 *
 * The account is closed straight away: disabled, signed out of every app and browser, and
 * any live subscription set to cancel so it is not charged again. An admin then deletes the
 * account and its business data from Admin > Users (filter "Deletion requested"), inside the
 * windows the privacy policy promises (profile 30 days, business data up to 90 days).
 */
class AccountDeletionService
{
    public function __construct(
        private readonly SubscriptionCancellationService $cancellation,
    ) {}

    /** Why $user cannot close their own account, or null if they can. */
    public function cannotRequestReason(User $user): ?string
    {
        if ($user->hasRole('admin')) {
            return __('Admin accounts cannot be closed here. Ask another admin to remove the account.');
        }

        return null;
    }

    public function request(User $user): void
    {
        foreach ($user->businesses()->get() as $business) {
            $this->stopRenewal($business, $user);
        }

        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'deletion_requested_at' => $user->deletion_requested_at ?? now(),
                'is_active' => false,
            ])->save();

            // Signs the user out everywhere: app tokens now, browser sessions here and
            // through EnsureAccountIsActive on their next request.
            $user->tokens()->delete();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
        });
    }

    /** Sets an owned business's live Stripe subscription to cancel at period end, if it has one. */
    private function stopRenewal(Business $business, User $user): void
    {
        try {
            $this->cancellation->change($business, $user, true);
        } catch (SubscriptionActionException $e) {
            // 422: nothing live, or already cancelling. 403: another user pays for it.
            // 502: Stripe failed - the admin's delete refuses while it is still live.
            if ($e->status >= 500) {
                report($e);
            }
        }
    }
}
