<?php

namespace Modules\Pos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Services\AccountDeletionService;
use Modules\Auth\Services\AffiliateService;
use Modules\Auth\Services\AuthService;
use Modules\Auth\Services\DesktopGoogleHandoffService;
use Modules\Auth\Services\EmailVerificationService;
use Modules\Auth\Services\PasswordResetService;
use Modules\Mail\Services\AutomatedEmailService;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessCategory;
use Modules\Business\Services\BranchService;
use Modules\Package\Models\Package;
use Modules\Payment\Models\Payment;
use Modules\Payment\Services\PaymentProvisioningService;
use Modules\Pos\Services\PosUserAvatarService;
use Modules\Pos\Services\PosWebAppHandoffService;

class PosAuthApiController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly PaymentProvisioningService $paymentProvisioningService,
        private readonly BranchService $branchService,
    ) {}

    public function token(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $user = User::query()->where('email', $validated['email'])->first();

        if ($user === null || ! Hash::check($validated['password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Your account has been disabled. Contact an administrator.'],
            ]);
        }

        $deviceName = $validated['device_name'] ?? 'pos-api-client';
        $token = $user->createToken($deviceName);
        UserActivityLog::record($user, UserActivityLog::PLATFORM_DESKTOP, UserActivityLog::EVENT_LOGIN, $request, $deviceName);

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'user' => $this->userPayload($user),
        ]);
    }

    /**
     * Sign-up step 1 pre-check, so the wizard can stop on the Account step
     * instead of failing at the final Pay step with "email already taken".
     */
    public function checkEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $available = $this->authService->isEmailAvailable($validated['email']);

        return response()->json([
            'available' => $available,
            'message'   => $available ? null : 'This email is already registered. Sign in instead, or use a different email.',
        ]);
    }

    public function register(Request $request, AffiliateService $affiliates): JsonResponse
    {
        $validated = $request->validate([
            // Optional affiliate referral code; the new account is credited to that affiliate.
            'referral_code'     => $affiliates->signupCodeRule(),
            'name'              => ['required', 'string', 'max:255'],
            'business_name'     => ['required', 'string', 'max:255'],
            'business_category' => ['required', 'string', 'max:120'],
            'package_id'        => ['nullable', 'integer', 'exists:packages,id'],
            // Free trial only: the package whose features to try.
            'trial_package_id'  => ['nullable', 'integer'],
            'features'          => ['nullable', 'array'],
            'features.*'        => ['string'],
            'email'             => ['required', 'email', 'max:255', 'unique:users,email'],
            'password'          => ['required', 'confirmed', Password::min(8)],
            'device_name'       => ['nullable', 'string', 'max:120'],
            'platform'          => ['nullable', 'string', Rule::in(['desktop', 'mobile', 'pos_lite'])],
            // First location (sign-up "Location" step). Optional so older clients
            // that don't send it keep working; when a name is sent, phone is required
            // (same rule as the web onboarding wizard).
            'multi_warehouse_branch' => ['nullable', 'boolean'],
            'branch_name'       => ['nullable', 'string', 'max:255'],
            'branch_address'    => ['nullable', 'string', 'max:2000'],
            'branch_phone'      => ['required_with:branch_name', 'nullable', 'string', 'max:40'],
            'branch_email'      => ['nullable', 'email', 'max:255'],
        ]);

        $platform = $validated['platform'] ?? 'desktop';

        $package = null;
        if (isset($validated['package_id'])) {
            $package = Package::query()->where('is_active', true)->visibleForPlatform($platform)->find($validated['package_id']);
            if (! $package) {
                throw ValidationException::withMessages([
                    'package_id' => ['The selected package is no longer available.'],
                ]);
            }
        }

        // The mobile app has no plan picker at sign-up. Without a package the new
        // business would be locked straight away, so it starts on the free trial.
        if (! $package && $platform === 'mobile') {
            $package = Package::activeTrialFor($platform);
        }

        $trialFeaturePackage = $this->paymentProvisioningService->resolveTrialFeaturePackage(
            $package, $validated['trial_package_id'] ?? null, $platform,
        );
        $featurePackage = $trialFeaturePackage ?? $package;

        $user = $this->authService->register([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => $validated['password'],
        ]);
        $affiliates->recordReferral($user, $validated['referral_code'] ?? null, $platform);

        $categorySlug  = $validated['business_category'];
        $categoryLabel = BusinessCategory::labelForSlug($categorySlug) ?? $categorySlug;

        $business = Business::create([
            'user_id'               => $user->id,
            'name'                  => $validated['business_name'],
            'category'              => $categoryLabel,
            'company_category_slug' => $categorySlug,
            'package_id'            => $package?->id,
        ]);

        // Save selected features. When a package is selected, its feature list is
        // authoritative — the client only shows those toggles as a locked preview,
        // so the submitted `features` array is ignored to prevent tampering.
        $allKeys     = array_keys(config('features.list', []));
        $sourceKeys  = $featurePackage ? ($featurePackage->features ?? []) : ($validated['features'] ?? []);
        $enabledKeys = array_fill_keys($sourceKeys, true);
        $features    = [];
        foreach ($allKeys as $k) { $features[$k] = isset($enabledKeys[$k]); }
        $features['account_management'] = true; // always on
        $business->setSetting('business.features', $features);

        if (! empty($validated['branch_name'])) {
            $this->createFirstBranch($business, $validated);
        }

        $payment = $this->paymentProvisioningService->createInitialPayment($business, $package, $user, $platform, $trialFeaturePackage);

        $deviceName = $validated['device_name'] ?? 'pos-api-client';
        $token = $user->createToken($deviceName);
        UserActivityLog::record($user, UserActivityLog::PLATFORM_DESKTOP, UserActivityLog::EVENT_REGISTER, $request, $deviceName);

        $requiresPayment = $payment !== null && $payment->payment_type === Payment::TYPE_SUBSCRIPTION;

        return response()->json([
            'token_type'   => 'Bearer',
            'access_token' => $token->plainTextToken,
            'user' => $this->userPayload($user),
            'business' => [
                'id'   => (int) $business->id,
                'name' => $business->name,
            ],
            'payment' => [
                'required' => $requiresPayment,
                'id'       => $requiresPayment ? $payment->id : null,
                'status'   => $requiresPayment ? $payment->payment_status : null,
                'amount'   => $requiresPayment ? (float) $payment->amount : null,
                'currency' => $requiresPayment ? $payment->currency : null,
            ],
            'trial' => [
                'active'  => $business->fresh()->isOnTrial(),
                'ends_at' => $business->fresh()->trial_ends_at?->toIso8601String(),
                'package' => $trialFeaturePackage ? ['id' => $trialFeaturePackage->id, 'name' => $trialFeaturePackage->name] : null,
            ],
        ], 201);
    }

    /**
     * Same as the web onboarding wizard (BusinessController): store the
     * single/multi-location choice, mark the branch intro as done so it isn't
     * shown again, and create the primary branch.
     */
    private function createFirstBranch(Business $business, array $validated): void
    {
        DB::transaction(function () use ($business, $validated): void {
            $business->setSetting('business.multi_warehouse_branch', (bool) ($validated['multi_warehouse_branch'] ?? false));

            Business::query()
                ->whereKey($business->id)
                ->whereNull('warehouse_branch_intro_acknowledged_at')
                ->update([
                    'warehouse_branch_intro_acknowledged_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->branchService->create($business, [
                'name'      => $validated['branch_name'],
                'address'   => $validated['branch_address'] ?? null,
                'phone'     => $validated['branch_phone'] ?? null,
                'email'     => $validated['branch_email'] ?? null,
                'is_active' => true,
            ]);
        });
    }

    public function businessCategories(): JsonResponse
    {
        return response()->json([
            'data' => BusinessCategory::optionsForSelect(),
        ]);
    }

    public function packages(Request $request): JsonResponse
    {
        $platform = in_array($request->query('platform'), ['mobile', 'pos_lite'], true)
            ? $request->query('platform')
            : 'desktop';

        // Public route — but a signed-in caller (adding another business) who
        // already used the free trial must not be offered it again.
        $packages = Package::query()
            ->where('is_active', true)
            ->visibleForPlatform($platform)
            ->offeredTo($request->user('sanctum'))
            ->get()
            ->map(fn (Package $package) => [
                'id'               => $package->id,
                'name'             => $package->name,
                'slug'             => $package->slug,
                'description'      => $package->description,
                'image_url'        => $package->image ? asset('storage/' . $package->image) : null,
                'price'            => (float) $package->price,
                'discounted_price' => $package->discounted_price !== null ? (float) $package->discounted_price : null,
                'currency'         => $package->currency,
                'currency_symbol'  => $package->currencySymbol(),
                'max_users'        => $package->max_users,
                'extra_user_price' => $package->extra_user_price !== null ? (float) $package->extra_user_price : null,
                'user_limit_label' => $package->userLimitLabel(),
                'extra_user_price_label' => $package->extraUserPriceLabel(),
                'is_free'         => $package->is_free,
                'is_trial'         => $package->is_trial,
                'trial_days'       => $package->is_trial ? $package->trialDays() : null,
                'is_mobile_only'   => $package->is_mobile_only,
                'supports_pos_lite' => $package->supports_pos_lite,
                'features'         => $package->features ?? [],
                'feature_labels'   => $package->featureLabels(),
            ])
            ->values();

        return response()->json(['data' => $packages]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => $this->userPayload($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->update($validated);

        return response()->json([
            'data' => $this->userPayload($user),
        ]);
    }

    /**
     * Profile photo upload. Accepts `avatar` or the desktop client's multipart `files[]`
     * (electronAPI.apiUpload always sends that field name) — only the first file is used.
     */
    public function uploadAvatar(Request $request, PosUserAvatarService $avatars): JsonResponse
    {
        $imageRules = ['file', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'];

        $request->validate([
            'avatar'  => ['nullable', ...$imageRules],
            'files'   => ['nullable', 'array', 'max:1'],
            'files.*' => $imageRules,
        ]);

        $file = $request->file('avatar') ?? ($request->file('files')[0] ?? null);
        if ($file === null) {
            throw ValidationException::withMessages([
                'avatar' => ['Choose an image to upload.'],
            ]);
        }

        $user = $request->user();
        $avatars->upload($user, $file);

        return response()->json([
            'data' => $this->userPayload($user),
        ]);
    }

    public function deleteAvatar(Request $request, PosUserAvatarService $avatars): JsonResponse
    {
        $user = $request->user();
        $avatars->remove($user);

        return response()->json([
            'data' => $this->userPayload($user),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password'         => ['required', 'confirmed', Password::min(8)],
        ]);

        if (! Hash::check($validated['current_password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->update(['password' => $validated['password']]);

        return response()->json([
            'message' => 'Password updated.',
        ]);
    }

    /** Mobile app Profile > Delete account: closes the account now; an admin finishes the deletion. */
    public function requestAccountDeletion(Request $request, AccountDeletionService $deletion): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['The password is incorrect.'],
            ]);
        }

        if ($reason = $deletion->cannotRequestReason($user)) {
            return response()->json(['message' => $reason], 403);
        }

        $deletion->request($user);

        return response()->json([
            'message' => 'Your account has been closed and will be permanently deleted within 30 days.',
        ]);
    }

    /** Step 1 of "forgot password": email a 6-digit reset code (same flow as the web /forgot-password page). */
    public function forgotPassword(Request $request, PasswordResetService $passwords, AutomatedEmailService $automated): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $passwords->sendCode($validated['email']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'We couldn\'t send the email right now. Please try again in a few minutes.',
            ], 503);
        }

        return response()->json([
            'message' => 'If an account exists for that email, a 6-digit reset code has been sent to it.',
            'expires_in_minutes' => $automated->otpMinutes(),
        ]);
    }

    /** Step 2: verify the code and set the new password. Revokes every existing token and session. */
    public function resetPassword(Request $request, PasswordResetService $passwords): JsonResponse
    {
        $validated = $request->validate([
            'email'    => ['required', 'email', 'max:255'],
            'otp'      => ['required', 'string', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $passwords->reset($validated['email'], $validated['otp'], $validated['password']);

        return response()->json([
            'message' => 'Password reset. Sign in with your new password.',
        ]);
    }

    /** Sign-up email verification: check the 6-digit code emailed at registration. */
    public function verifyEmail(Request $request, EmailVerificationService $verification): JsonResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'string', 'digits:6'],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $verification->verify($user, $validated['otp']);

        return response()->json([
            'message' => 'Email verified.',
            'user'    => $this->userPayload($user->refresh()),
        ]);
    }

    /** Email a new verification code (at most one per minute). */
    public function resendEmailVerification(Request $request, EmailVerificationService $verification): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        if (! $verification->isPending($user)) {
            return response()->json(['message' => 'Your email is already verified.', 'user' => $this->userPayload($user)]);
        }

        if ($wait = $verification->resendAvailableIn($user)) {
            return response()->json([
                'message'     => "Please wait {$wait} seconds before requesting another code.",
                'retry_after' => $wait,
            ], 429);
        }

        try {
            $verification->sendCode($user);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'We couldn\'t send the email right now. Please try again in a few minutes.',
            ], 503);
        }

        return response()->json([
            'message'            => 'A new verification code has been sent to '.$user->email.'.',
            'expires_in_minutes' => $verification->expiryMinutes(),
            'retry_after'        => EmailVerificationService::RESEND_SECONDS,
        ]);
    }

    /**
     * POST /api/v1/pos/auth/web-handoff — swap the one-time code from
     * GET /pos-app/launch for a Bearer token (POS web app opened from the
     * signed-in web dashboard). Same response shape as auth/token, plus the
     * business selected in the web session.
     */
    public function webHandoff(Request $request, PosWebAppHandoffService $handoff): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $deviceName = $validated['device_name'] ?? 'pos-web';
        $result = $handoff->redeem($validated['code'], $deviceName);

        if ($result === null) {
            return response()->json([
                'message' => 'This sign-in link has expired. Please sign in again.',
            ], 401);
        }

        UserActivityLog::record($result['user'], UserActivityLog::PLATFORM_WEB, UserActivityLog::EVENT_LOGIN, $request, $deviceName);

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $result['token'],
            'user' => $this->userPayload($result['user']),
            'business_id' => $result['business_id'],
        ]);
    }

    /**
     * POST /api/v1/pos/auth/google/exchange - swap the one-time code the
     * browser handed to the desktop app (socibiz://oauth?code=…&state=…) after
     * "Continue with Google" for a Bearer token. Same response shape as
     * auth/token, plus `is_new_user` for accounts the Google sign-in just created.
     */
    public function googleExchange(Request $request, DesktopGoogleHandoffService $handoff): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:128'],
            'state' => ['required', 'string', 'max:128'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $result = $handoff->redeem($validated['code'], $validated['state']);

        if ($result === null) {
            return response()->json([
                'message' => 'This Google sign-in has expired. Please try again.',
            ], 401);
        }

        $user = $result['user'];
        $deviceName = $validated['device_name'] ?? 'pos-api-client';
        $token = $user->createToken($deviceName);

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'user' => $this->userPayload($user),
            'is_new_user' => $result['is_new_user'],
        ]);
    }

    public function revoke(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Token revoked.',
        ]);
    }

    /**
     * User shape shared by token / register / me / profile. `email_verification_required`
     * tells the desktop clients to show their "enter the code" screen before anything else.
     */
    private function userPayload($user): array
    {
        $pending = $user instanceof User && app(EmailVerificationService::class)->isPending($user);

        return [
            'id'                          => (int) $user->id,
            'name'                        => $user->name,
            'email'                       => $user->email,
            'avatar_url'                  => $user instanceof User ? app(PosUserAvatarService::class)->url($user) : null,
            'email_verified'            => ! $pending,
            // Set only once the sign-up code was actually entered — legacy accounts stay null.
            'email_verified_at'           => $user->email_verified_at?->toIso8601String(),
            'email_verification_required' => $pending,
            'email_verification_minutes'  => $pending ? app(EmailVerificationService::class)->expiryMinutes() : null,
        ];
    }
}
