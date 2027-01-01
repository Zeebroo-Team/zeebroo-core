<?php

namespace Modules\Business\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Account\Models\Account;
use Modules\Business\Models\Business;
use Modules\Business\Services\BranchService;
use Modules\Business\Services\BusinessBrandCopyGeneratorService;
use Modules\Business\Services\BusinessProfileSettingSync;
use Modules\Business\Services\BusinessService;
use Modules\Business\Services\GoogleBusinessProfileApiClient;
use Modules\Business\Support\BrandCompanyCategoryCatalog;
use Modules\Business\Support\LogoGenerationCatalog;
use Modules\Package\Models\Package;
use Modules\Payment\Models\Payment;
use Modules\Payment\Services\PaymentProvisioningService;
use Modules\Payment\Services\StripeSubscriptionService;
use Modules\Settings\Services\SettingsService;
use Illuminate\Validation\ValidationException;

class BusinessController extends Controller
{
    private const FEATURE_KEYS = [
        'account_management',
        'automation_editor',
        'bill_management',
        'developers',
        'ecommerce',
        'hotel_management',
        'human_resources',
        'mail',
        'point_of_sale',
        'product_management',
        'sales_management',
        'service_management',
        'social_media_campaign',
        'stock_management',
    ];

    public function __construct(
        private readonly BusinessService $businessService,
        private readonly BranchService $branchService,
        private readonly BusinessProfileSettingSync $businessProfileSettingSync,
        private readonly SettingsService $settingsService,
        private readonly GoogleBusinessProfileApiClient $googleBusinessProfileApiClient,
        private readonly StripeSubscriptionService $stripeSubscriptionService,
        private readonly PaymentProvisioningService $paymentProvisioningService,
    ) {}

    /**
     * Shown exactly once, right after onboarding finishes (free finish or paid
     * checkout success) — marked immediately so refreshing or coming back to
     * this URL later never shows it again. Existing businesses were backfilled
     * by the migration that added this column, so only freshly created ones
     * ever land here.
     */
    public function platformChoice(Request $request): ViewContract|RedirectResponse
    {
        $business = Business::currentForNavbar($request->user());
        if (! $business instanceof Business) {
            return redirect()->route('dashboard');
        }

        $isOwner = (int) $business->user_id === (int) $request->user()->id;

        $request->session()->forget(Business::PLATFORM_CHOICE_SESSION_KEY);
        if ($isOwner && $business->platform_choice_shown_at === null) {
            $business->forceFill(['platform_choice_shown_at' => now()])->save();
        }

        $latestDesktopRelease = \Modules\AppConnection\Models\AppRelease::latestStable();
        $latestLiteRelease = \Modules\AppConnection\Models\AppRelease::latestStable(\Modules\AppConnection\Models\AppRelease::APP_LITE);

        // Plan and payment details are the owner's business — team members only get the platforms.
        $pendingPayment = $isOwner
            ? $business->payments()
                ->where('payment_type', Payment::TYPE_SUBSCRIPTION)
                ->whereIn('payment_status', [Payment::STATUS_PENDING, Payment::STATUS_FAILED, Payment::STATUS_CANCELED])
                ->whereNull('metadata->superseded')
                ->latest()
                ->first()
            : null;

        return view('business::platform-choice', [
            'latestDesktopRelease' => $latestDesktopRelease,
            'latestLiteRelease' => $latestLiteRelease,
            'currentPackage' => $isOwner ? $business->package : null,
            'detectedOs' => $this->detectOsFromUserAgent($request->userAgent() ?? ''),
            // Phones can't run the desktop app - the page puts the web app first for them.
            'isPhone' => (bool) preg_match('/Android|iPhone|iPad|iPod/i', $request->userAgent() ?? ''),
            'pendingPayment' => $pendingPayment,
            'isOwner' => $isOwner,
            'canSwitchPlan' => $isOwner && $business->hasUnpaidFirstPlan(),
        ]);
    }

    /**
     * Identifies the visitor's desktop OS from the request's User-Agent header
     * so the "Download Desktop App" button can point at the right installer
     * on first render, without waiting on client-side JS.
     */
    private function detectOsFromUserAgent(string $userAgent): string
    {
        if (preg_match('/Mac OS X|Macintosh/i', $userAgent)) {
            return 'macos';
        }

        if (preg_match('/Linux/i', $userAgent) && ! preg_match('/Android/i', $userAgent)) {
            return 'linux';
        }

        return 'windows';
    }

    public function map(Request $request): ViewContract|RedirectResponse
    {
        $business = Business::currentForNavbar($request->user());
        if (! $business instanceof Business) {
            return redirect()->route('dashboard')->withErrors(['business' => 'Create a business profile first.']);
        }

        $today = \Illuminate\Support\Carbon::today();

        $loans = \Illuminate\Support\Facades\Schema::hasTable('loans')
            ? \Modules\Account\Models\Loan::where('business_id', $business->id)
                ->orderBy('name')->get(['id', 'name', 'borrowed_amount'])
            : collect();

        $rentals = \Illuminate\Support\Facades\Schema::hasTable('rentals')
            ? \Modules\Account\Models\Rental::where('business_id', $business->id)
                ->orderBy('property_type')->get(['id', 'property_type', 'purpose', 'recurring_cost'])
            : collect();

        $bills = \Illuminate\Support\Facades\Schema::hasTable('bills')
            ? \Modules\Account\Models\Bill::where('business_id', $business->id)
                ->orderBy('name')
                ->get(['id', 'name', 'bill_category', 'recurring_cost', 'due_date', 'first_installment_due_date'])
                ->map(fn ($b) => [
                    'id'      => $b->id,
                    'name'    => $b->name,
                    'cat'     => $b->bill_category ?? 'other',
                    'amount'  => (float) $b->recurring_cost,
                    'overdue' => ($b->due_date ?? $b->first_installment_due_date)?->lt($today) ?? false,
                ])
            : collect();

        $modifications = \Illuminate\Support\Facades\Schema::hasTable('modifications')
            ? \Modules\Modification\Models\Modification::where('business_id', $business->id)
                ->orderBy('name')->get(['id', 'name', 'estimated_cost'])
            : collect();

        $employees = \Illuminate\Support\Facades\Schema::hasTable('hr_employees')
            ? \Modules\HRManagement\Models\Employee::where('business_id', $business->id)
                ->orderBy('full_name')->get(['id', 'full_name', 'employment_type'])
            : collect();

        return view('business::map', [
            'title'         => 'Business Map',
            'heading'       => 'Business Map',
            'business'      => $business,
            'loans'         => $loans,
            'rentals'       => $rentals,
            'bills'         => $bills,
            'modifications' => $modifications,
            'employees'     => $employees,
        ]);
    }

    public function profile(Request $request): ViewContract|RedirectResponse
    {
        $business = Business::currentForNavbar($request->user());
        if (! $business instanceof Business) {
            return redirect()->route('dashboard')->withErrors(['business' => 'Create a business profile first.']);
        }
        abort_unless((int) $business->user_id === (int) $request->user()->id, 403);
        $business->load(['branches' => static fn ($q) => $q->orderBy('name')->orderBy('id')]);

        $brandFeatures = [];
        $rawFeatures = $business->brand_features;
        if (is_array($rawFeatures)) {
            foreach ($rawFeatures as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $brandFeatures[] = [
                    'title' => (string) ($item['title'] ?? ''),
                    'content' => (string) ($item['content'] ?? ''),
                ];
            }
        }

        return view('business::profile', [
            'title' => 'Business profile',
            'heading' => 'Business profile',
            'business' => $business,
            'logoAiCategories' => LogoGenerationCatalog::categories(),
            'logoAiStyles' => LogoGenerationCatalog::styles(),
            'logoAiBackgrounds' => LogoGenerationCatalog::backgrounds(),
            'brandCategories' => BrandCompanyCategoryCatalog::options(),
            'brandFeatures' => $brandFeatures,
            'googleBp' => [
                'oauthConnected' => $this->googleBusinessProfileApiClient->userHasGoogleConnection($request->user()),
                'manageScopeConfigured' => (bool) config('services.google.business_manage_scope'),
                'linkedResource' => $business->google_location_resource,
                'linkedTitle' => $business->google_location_title_cache,
            ],
        ]);
    }

    public function updateBrand(Request $request): RedirectResponse
    {
        $business = Business::currentForNavbar($request->user());
        if (! $business instanceof Business) {
            return redirect()->route('dashboard')->withErrors(['business' => 'Create a business profile first.']);
        }
        abort_unless((int) $business->user_id === (int) $request->user()->id, 403);

        $slugKeys = array_column(BrandCompanyCategoryCatalog::options(), 'value');

        $validated = $request->validate([
            'company_category_slug' => ['required', 'string', Rule::in($slugKeys)],
            'short_description' => ['nullable', 'string', 'max:360'],
            'description' => ['nullable', 'string', 'max:6000'],
            'feature_items' => ['nullable', 'array', 'max:12'],
            'feature_items.*.title' => ['nullable', 'string', 'max:140'],
            'feature_items.*.content' => ['nullable', 'string', 'max:2000'],
        ]);

        $rows = [];
        foreach ($validated['feature_items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $t = trim((string) ($item['title'] ?? ''));
            $body = trim((string) ($item['content'] ?? ''));
            if ($t === '' && $body === '') {
                continue;
            }
            $rows[] = [
                'title' => $t !== '' ? $t : 'Feature',
                'content' => $body,
            ];
        }
        if (count($rows) > 12) {
            $rows = array_slice($rows, 0, 12);
        }

        $slug = $validated['company_category_slug'];
        $label = BrandCompanyCategoryCatalog::labelsByValue()[$slug] ?? $slug;

        $short = isset($validated['short_description']) ? trim((string) $validated['short_description']) : '';
        $long = isset($validated['description']) ? trim((string) $validated['description']) : '';

        $business->update([
            'company_category_slug' => $slug,
            'category' => $label,
            'short_description' => $short === '' ? null : $short,
            'description' => $long === '' ? null : $long,
            'brand_features' => $rows === [] ? null : $rows,
        ]);

        /** @var Business $synced */
        $synced = $business->fresh();
        $this->businessProfileSettingSync->mirrorModelToSettings($this->settingsService, $synced);

        return redirect()->route('business.profile')->with('status', 'Brand profile saved.');
    }

    public function generateBrandCopy(Request $request, BusinessBrandCopyGeneratorService $generator): JsonResponse
    {
        $business = Business::currentForNavbar($request->user());
        if (! $business instanceof Business) {
            return response()->json(['error' => 'No business selected.'], 404);
        }
        abort_unless((int) $business->user_id === (int) $request->user()->id, 403);

        $slugKeys = array_column(BrandCompanyCategoryCatalog::options(), 'value');

        $validated = $request->validate([
            'kind' => ['required', 'string', Rule::in(['short', 'full', 'both'])],
            'company_category_slug' => ['required', 'string', Rule::in($slugKeys)],
            'hint' => ['nullable', 'string', 'max:2000'],
            'existing_short_description' => ['nullable', 'string', 'max:360'],
            'existing_description' => ['nullable', 'string', 'max:6000'],
        ]);

        $result = $generator->generate(
            $business,
            $validated['kind'],
            isset($validated['hint']) ? (string) $validated['hint'] : null,
            $validated['existing_short_description'] ?? null,
            $validated['existing_description'] ?? null,
            $validated['company_category_slug'],
        );

        return response()->json($result, isset($result['error']) ? 422 : 200);
    }

    public function updateLogo(Request $request): RedirectResponse
    {
        $business = Business::currentForNavbar($request->user());
        if (! $business instanceof Business) {
            return redirect()->route('dashboard')->withErrors(['business' => 'Create a business profile first.']);
        }
        abort_unless((int) $business->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'logo' => ['required', 'image', 'mimes:jpeg,png,gif,webp', 'max:2048'],
        ]);

        $path = $validated['logo']->store('business-logos/'.$business->id, 'public');
        $oldPath = $business->logo_path;
        $business->update(['logo_path' => $path]);
        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return redirect()->route('business.profile')->with('status', 'Logo updated.');
    }

    public function storeCreatorLogo(Request $request): RedirectResponse
    {
        $business = Business::currentForNavbar($request->user());
        if (! $business instanceof Business) {
            return redirect()->route('dashboard')->withErrors(['business' => 'Create a business profile first.']);
        }
        abort_unless((int) $business->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'creator_png' => ['required', 'string', 'max:4_000_000'],
        ]);

        $payload = $validated['creator_png'];
        if (str_contains($payload, ',')) {
            $payload = substr($payload, strpos($payload, ',') + 1);
        }

        $binary = base64_decode($payload, true);
        if ($binary === false) {
            return redirect()->route('business.profile')->withErrors(['creator_png' => 'Invalid image data.']);
        }

        $length = strlen($binary);
        if ($length < 32 || $length > 2_500_000) {
            return redirect()->route('business.profile')->withErrors(['creator_png' => 'Image size not allowed.']);
        }

        if (substr($binary, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return redirect()->route('business.profile')->withErrors(['creator_png' => 'Only PNG is supported.']);
        }

        $meta = @getimagesizefromstring($binary);
        if ($meta === false || (($meta['mime'] ?? '') !== 'image/png')) {
            return redirect()->route('business.profile')->withErrors(['creator_png' => 'Could not validate PNG image.']);
        }

        [$w, $h] = $meta;
        if ($w > 1024 || $h > 1024 || $w < 16 || $h < 16) {
            return redirect()->route('business.profile')->withErrors(['creator_png' => 'Image must be between 16×16 and 1024×1024 pixels.']);
        }

        $path = 'business-logos/'.$business->id.'/creator-'.(string) Str::uuid().'.png';
        Storage::disk('public')->put($path, $binary);

        $oldPath = $business->logo_path;
        $business->update(['logo_path' => $path]);
        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return redirect()->route('business.profile')->with('status', 'Generated logo saved.');
    }

    public function destroyLogo(Request $request): RedirectResponse
    {
        $business = Business::currentForNavbar($request->user());
        if (! $business instanceof Business) {
            return redirect()->route('dashboard')->withErrors(['business' => 'Create a business profile first.']);
        }
        abort_unless((int) $business->user_id === (int) $request->user()->id, 403);

        $oldPath = $business->logo_path;
        $business->update(['logo_path' => null]);
        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }

        return redirect()->route('business.profile')->with('status', 'Logo removed.');
    }

    public function acknowledgeWarehouseIntro(Request $request): RedirectResponse
    {
        $business = Business::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->first();

        if (! $business instanceof Business) {
            return redirect()->route('dashboard')->withErrors(['business' => 'No business profile found.']);
        }

        if (Business::query()->whereKey($business->id)->whereNotNull('warehouse_branch_intro_acknowledged_at')->exists()) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validate([
            'multi_warehouse_branch' => ['required', Rule::in(['0', '1'])],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'address' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $enabled = $validated['multi_warehouse_branch'] === '1';

        $branchData = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'address' => $validated['address'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];

        $updatedRows = 0;

        DB::transaction(function () use ($business, $enabled, &$updatedRows, $branchData): void {
            $business->setSetting('business.multi_warehouse_branch', $enabled);
            $updatedRows = Business::query()
                ->whereKey($business->id)
                ->whereNull('warehouse_branch_intro_acknowledged_at')
                ->update([
                    'warehouse_branch_intro_acknowledged_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->branchService->create($business, $branchData);
        });

        /** @var int|string $bizId */
        $bizId = $business->getKey();
        if ($updatedRows > 0) {
            session()->put('warehouse_intro_ack.'.$bizId, true);
        }

        $status = $enabled
            ? 'Multi-location mode on—we saved your choice and primary location.'
            : 'Single location saved—we captured your premises details and hid branch management shortcuts.';

        return redirect()->route('dashboard')->with('status', $status);
    }

    public function storeOnboarding(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company_category_slug' => [
                'required',
                'string',
                'max:64',
                Rule::exists('business_categories', 'slug')->where(fn ($q) => $q->where('is_active', true)),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'package_id' => ['nullable', 'integer', 'exists:packages,id'],
            'trial_package_id' => ['nullable', 'integer'],
            'features' => ['nullable', 'array'],
            'features.*' => ['boolean'],
            'multi_warehouse_branch' => ['nullable', Rule::in(['0', '1'])],
            // The 3-step wizard doesn't ask for a location: the first one is named after the
            // business and its details are filled in later from the branch settings.
            'branch_name' => ['nullable', 'string', 'max:255'],
            'branch_description' => ['nullable', 'string', 'max:5000'],
            'branch_address' => ['nullable', 'string', 'max:2000'],
            'branch_phone' => ['nullable', 'string', 'max:40'],
            'branch_email' => ['nullable', 'email', 'max:255'],
            'data_storage_type' => ['required', Rule::in(['online', 'self_hosted'])],
            'data_agreement_accepted' => ['required_if:data_storage_type,online', 'nullable', 'accepted'],
            'vault_enabled' => ['nullable', Rule::in(['0', '1'])],
            'vault_server_url' => ['nullable', 'url', 'max:500'],
            'vault_api_token' => ['nullable', 'string', 'max:500'],
            'vault_backup_frequency' => ['nullable', Rule::in(['hourly', 'daily', 'weekly'])],
            'vault_encryption_key' => ['nullable', 'string', 'max:500'],
        ]);

        $package = null;
        if (isset($validated['package_id'])) {
            $package = Package::query()->where('is_active', true)->visibleForPlatform('desktop')->offeredTo($request->user())->find($validated['package_id']);
            if (! $package) {
                throw ValidationException::withMessages([
                    'package_id' => ['The selected package is no longer available.'],
                ]);
            }
        }

        // Free trial: the user picks which package's features to try.
        $trialFeaturePackage = $this->paymentProvisioningService->resolveTrialFeaturePackage(
            $package, $validated['trial_package_id'] ?? null, 'desktop', required: true,
        );
        $featurePackage = $trialFeaturePackage ?? $package;

        $slug = $validated['company_category_slug'];
        $label = BrandCompanyCategoryCatalog::labelsByValue()[$slug] ?? $slug;

        $business = $this->businessService->upsertForUser($request->user(), [
            'name' => $validated['name'],
            'category' => $label,
            'company_category_slug' => $slug,
            'description' => $validated['description'] ?? null,
            'package_id' => $package?->id,
        ]);

        // Save selected features. When a package is selected, its feature list is
        // authoritative — the step-4 preview only shows those toggles as a locked
        // read-only display, so the submitted `features` array is ignored here to
        // prevent tampering.
        $allKeys = array_keys(config('features.list', self::FEATURE_KEYS));
        $features = [];
        if ($featurePackage) {
            $enabledKeys = array_fill_keys($featurePackage->features ?? [], true);
            foreach ($allKeys as $key) {
                $features[$key] = isset($enabledKeys[$key]);
            }
        } else {
            foreach ($allKeys as $key) {
                $features[$key] = (bool) ($validated['features'][$key] ?? false);
            }
            if (! ($features['stock_management'] ?? false) || ! ($features['product_management'] ?? false)) {
                $features['point_of_sale'] = false;
            }
        }
        $features['account_management'] = true; // always required
        $business->setSetting('business.features', $features);

        $multiEnabled = ($validated['multi_warehouse_branch'] ?? '0') === '1';
        $branchData = [
            'name' => $validated['branch_name'] ?? $validated['name'],
            'description' => $validated['branch_description'] ?? null,
            'address' => $validated['branch_address'] ?? null,
            'phone' => $validated['branch_phone'] ?? null,
            'email' => $validated['branch_email'] ?? $request->user()->email,
            'is_active' => $request->boolean('branch_is_active', true),
        ];

        DB::transaction(function () use ($business, $multiEnabled, $branchData): void {
            $business->setSetting('business.multi_warehouse_branch', $multiEnabled);

            Business::query()
                ->whereKey($business->id)
                ->whereNull('warehouse_branch_intro_acknowledged_at')
                ->update([
                    'warehouse_branch_intro_acknowledged_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->branchService->create($business, $branchData);
        });

        $storageType = $validated['data_storage_type'];
        $business->setSetting('business.data_storage_type', $storageType);
        if ($storageType === 'online') {
            $business->setSetting('business.data_agreement_accepted', true);
        } else {
            $vaultOn = ($validated['vault_enabled'] ?? '0') === '1';
            $business->setSetting('business.vault_enabled', $vaultOn);
            if ($vaultOn) {
                $business->setSetting('business.vault_config', [
                    'server_url'       => $validated['vault_server_url'] ?? null,
                    'backup_frequency' => $validated['vault_backup_frequency'] ?? 'daily',
                ]);
                if (! empty($validated['vault_api_token'])) {
                    $business->setSetting('business.vault_api_token', $validated['vault_api_token']);
                }
                if (! empty($validated['vault_encryption_key'])) {
                    $business->setSetting('business.vault_encryption_key', $validated['vault_encryption_key']);
                }
            }
        }

        /** @var int|string $bizId */
        $bizId = $business->getKey();
        session()->put('warehouse_intro_ack.'.$bizId, true);

        return $this->finalizeOnboardingPayment($business, $package, $request->user(), $trialFeaturePackage);
    }

    /**
     * Step 7 of the onboarding wizard: the selected package is billed as a
     * monthly Stripe subscription. Free / no-package setups finish
     * immediately; paid packages log a pending Payment row and redirect to
     * Stripe Checkout — the row is only marked succeeded once Stripe
     * confirms the charge (see PaymentController::success/webhook).
     */
    private function finalizeOnboardingPayment(Business $business, ?Package $package, User $user, ?Package $trialFeaturePackage = null): RedirectResponse
    {
        $payment = $this->paymentProvisioningService->createInitialPayment($business, $package, $user, 'desktop', $trialFeaturePackage);

        if (! $payment || $payment->payment_type !== Payment::TYPE_SUBSCRIPTION) {
            return redirect()->route('business.platform-choice')->with('status', 'Business profile saved.');
        }

        $amount = (float) $payment->amount;

        try {
            $session = $this->stripeSubscriptionService->createSubscriptionCheckoutSession(
                $payment,
                $business,
                $package,
                $amount,
                route('payment.checkout.success'),
                route('payment.checkout.cancel', ['payment' => $payment->id]),
            );
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('business.platform-choice')
                ->withErrors(['payment' => 'Your business profile was saved, but we could not start Stripe checkout. Please try again.']);
        }

        $payment->update(['stripe_checkout_session_id' => $session->id]);

        return redirect()->away($session->url);
    }

    public function updateFeatures(Request $request): JsonResponse
    {
        $business = Business::currentForNavbar($request->user());
        if (! $business instanceof Business) {
            return response()->json(['error' => 'No business found.'], 404);
        }
        abort_unless((int) $business->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'features'   => ['required', 'array'],
            'features.*' => ['boolean'],
        ]);

        $features = [];
        foreach (array_keys(config('features.list', self::FEATURE_KEYS)) as $key) {
            $features[$key] = (bool) ($validated['features'][$key] ?? false);
        }
        $features['account_management'] = true; // always required
        // POS requires both stock and product management
        if (! $features['stock_management'] || ! $features['product_management']) {
            $features['point_of_sale'] = false;
        }
        $business->setSetting('business.features', $features);

        return response()->json(['ok' => true, 'features' => $features]);
    }
}
