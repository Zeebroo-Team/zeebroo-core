<?php

namespace Modules\Business\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Account\Models\Bill;
use Modules\Account\Models\Loan;
use Modules\Account\Models\Rental;
use Modules\FileManager\Models\FileManagerFile;
use Modules\FileManager\Models\FileManagerFolder;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductBrand;
use Modules\Product\Models\ProductCategory;
use Modules\Product\Models\ProductCountry;
use Modules\Product\Models\ProductBarcodeSheet;
use Modules\Product\Models\ProductDiscount;
use Modules\Product\Models\ProductUnit;
use Modules\Product\Models\SaleCampaign;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Models\Purchase;
use Modules\Purchase\Models\Supplier;
use Modules\HRManagement\Models\AllowanceType;
use Modules\HRManagement\Models\AttendanceRecord;
use Modules\HRManagement\Models\Department;
use Modules\HRManagement\Models\Employee;
use Modules\HRManagement\Models\HrBusinessHoliday;
use Modules\HRManagement\Models\HrComplaint;
use Modules\HRManagement\Models\JobTitle;
use Modules\HRManagement\Models\LeaveRequest;
use Modules\HRManagement\Models\PayrollCustomTemplate;
use Modules\HRManagement\Models\PayrollCycle;
use Modules\HRManagement\Models\PayrollRuleSet;
use Modules\Modification\Models\Modification;
use Modules\Package\Models\BusinessFeatureOverride;
use Modules\Package\Models\Package;
use Modules\Payment\Models\Payment;
use Modules\Settings\Concerns\HasSettings;

class Business extends Model
{
    use HasSettings;

    /**
     * Session flag that re-arms the Get Started page for team members. Their
     * prompt can't live in platform_choice_shown_at — that column belongs to
     * the owner's row, so a member's login would re-prompt the owner.
     */
    public const PLATFORM_CHOICE_SESSION_KEY = 'platform_choice_pending';

    /** Members (non-owner users assigned to this business). */
    public function members(): HasMany
    {
        return $this->hasMany(BusinessMember::class);
    }

    /** Whether a given user can access this business (owner or active member). */
    public static function canAccess(User $user, self $business): bool
    {
        if ((int) $business->user_id === (int) $user->id) {
            return true;
        }

        return $business->members()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();
    }

    /** Active member record for a user, or null if they are the owner / not a member. */
    public function memberFor(User $user): ?BusinessMember
    {
        if ((int) $this->user_id === (int) $user->id) {
            return null; // owner, not a member record
        }

        return $this->members()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();
    }

    protected $fillable = [
        'user_id',
        'name',
        'category',
        'company_category_slug',
        'description',
        'short_description',
        'brand_features',
        'google_location_resource',
        'google_location_title_cache',
        'logo_path',
        'warehouse_branch_intro_acknowledged_at',
        'platform_choice_shown_at',
        'package_id',
    ];

    protected function casts(): array
    {
        return [
            'warehouse_branch_intro_acknowledged_at' => 'datetime',
            'platform_choice_shown_at' => 'datetime',
            'google_location_linked_at' => 'datetime',
            'brand_features' => 'array',
            'has_unlimited_access' => 'boolean',
            'has_manual_features' => 'boolean',
            'payment_grace_days' => 'integer',
            'max_users_override' => 'integer',
            'trial_ends_at' => 'datetime',
            'trial_reminder_sent_at' => 'datetime',
        ];
    }

    /** Running on a free-trial package (expired or not). Cleared once the business picks another plan. */
    public function isOnTrial(): bool
    {
        return $this->trial_ends_at !== null;
    }

    /** The trial period has run out and no other plan was chosen yet — access locks until they do. */
    public function trialHasExpired(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isPast();
    }

    /**
     * No package, no trial and no admin feature grant (unlimited access or
     * manual features) — the owner must pick a package before the business
     * can be used. Admins who want a package-less business to keep working
     * grant unlimited access or manual features instead.
     */
    public function needsPackage(): bool
    {
        return $this->package_id === null
            && $this->trial_ends_at === null
            && ! $this->has_unlimited_access
            && ! $this->has_manual_features;
    }

    /**
     * Signed up straight onto a paid plan but never completed a payment for it
     * (closed Stripe Checkout, card declined). The owner may still pick another
     * plan or the free trial instead of being stuck with that one bill.
     * A business that has ever paid is not in this state - a failed renewal
     * must be settled as usual.
     */
    public function hasUnpaidFirstPlan(): bool
    {
        if ($this->package_id === null || $this->trial_ends_at !== null
            || $this->has_unlimited_access || $this->has_manual_features) {
            return false;
        }

        $subscriptions = $this->payments()->where('payment_type', Payment::TYPE_SUBSCRIPTION)->get();

        return ! $subscriptions->contains(fn (Payment $p) => $p->isSucceeded() || $p->payment_status === Payment::STATUS_REFUNDED || $p->stripe_subscription_id !== null)
            && $subscriptions->contains(fn (Payment $p) => ! $p->isPlanChange()
                && (int) $p->package_id === (int) $this->package_id
                && in_array($p->payment_status, [Payment::STATUS_PENDING, Payment::STATUS_FAILED, Payment::STATUS_CANCELED], true));
    }

    /** Whole days left in an active trial (0 on the last day), or null when not on a running trial. */
    public function trialDaysLeft(): ?int
    {
        if ($this->trial_ends_at === null || $this->trial_ends_at->isPast()) {
            return null;
        }

        return (int) floor(now()->diffInSeconds($this->trial_ends_at) / 86400);
    }

    /** Days this business's unpaid subscription payments stay open before access locks. */
    public function paymentGraceDays(): int
    {
        return $this->payment_grace_days ?? (int) config('subscription.grace_period_days', 2);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Public URL for the stored logo, or null if none. */
    public function logoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return asset('storage/'.$this->logo_path);
    }

    public static function defaultLogoPlaceholderUrl(): string
    {
        return asset('images/business-logo-placeholder.svg');
    }

    /** True when the business has uploaded a custom logo file. */
    public function hasCustomLogo(): bool
    {
        return filled($this->logo_path);
    }

    /**
     * Whether a Feature Manager feature (business.features.{key}) is enabled
     * for this business. Unset keys default to enabled, matching the
     * Feature Manager UI's own fallback — unless an admin has restricted
     * this business's package/overrides to exclude the feature entirely,
     * which always wins regardless of the business's own toggle.
     */
    public function hasFeature(string $key): bool
    {
        if (! in_array($key, $this->effectiveFeatureKeys(), true)) {
            return false;
        }

        $features = (array) $this->getSetting('business.features', []);

        return (bool) ($features[$key] ?? true);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /** The package whose features are unlocked during the free trial (chosen at sign-up). */
    public function trialPackage(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'trial_package_id');
    }

    /**
     * The package that decides which features this business can use: the
     * package picked to try while it runs on the free-trial package, otherwise
     * its own package. Billing, user seats and expiry still follow package_id.
     */
    public function featurePackage(): ?Package
    {
        $package = $this->relationLoaded('package') ? $this->package : $this->package()->first();

        if ($package?->is_trial && $this->trial_package_id !== null) {
            $tried = $this->relationLoaded('trialPackage') ? $this->trialPackage : $this->trialPackage()->first();
            if ($tried !== null) {
                return $tried;
            }
        }

        return $package;
    }

    public function featureOverrides(): HasMany
    {
        return $this->hasMany(BusinessFeatureOverride::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('created_at');
    }

    /**
     * The subscription payment (if any) that's past its `due_at` deadline —
     * used to gate POS access until it's settled. Null when nothing is overdue.
     */
    public function overdueSubscriptionPayment(): ?Payment
    {
        $overdue = $this->payments()
            ->where('payment_type', Payment::TYPE_SUBSCRIPTION)
            ->whereIn('payment_status', [Payment::STATUS_PENDING, Payment::STATUS_FAILED, Payment::STATUS_CANCELED])
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->latest('due_at')
            ->first();

        return $overdue && ! $this->subscriptionSettledSince($overdue) ? $overdue : null;
    }

    /**
     * The unpaid subscription payment still inside its grace period
     * (Payment::gracePeriodDaysFor()) — used to warn the business before
     * overdueSubscriptionPayment() starts locking access. Null when nothing
     * is due.
     */
    public function dueSubscriptionPayment(): ?Payment
    {
        $due = $this->payments()
            ->where('payment_type', Payment::TYPE_SUBSCRIPTION)
            ->whereIn('payment_status', [Payment::STATUS_PENDING, Payment::STATUS_FAILED, Payment::STATUS_CANCELED])
            ->whereNotNull('due_at')
            ->where('due_at', '>=', now())
            ->reorder('due_at')
            ->first();

        return $due && ! $this->subscriptionSettledSince($due) ? $due : null;
    }

    /**
     * A later subscription payment already succeeded — e.g. an abandoned
     * checkout or a failed renewal charge was followed by a successful one —
     * so the business has since paid and this stale row should no longer
     * warn or gate access.
     */
    private function subscriptionSettledSince(Payment $payment): bool
    {
        return $this->payments()
            ->where('payment_type', Payment::TYPE_SUBSCRIPTION)
            ->where('payment_status', Payment::STATUS_SUCCEEDED)
            ->where('created_at', '>', $payment->created_at)
            ->exists();
    }

    /**
     * True once a cancelled subscription has run past its paid period — the
     * customer chose to cancel and no other subscription is still active.
     */
    public function subscriptionHasEnded(): bool
    {
        $subs = $this->payments()
            ->where('payment_type', Payment::TYPE_SUBSCRIPTION)
            ->whereNotNull('stripe_subscription_id')
            ->get();

        if ($subs->isEmpty() || $subs->contains(fn (Payment $p) => in_array($p->stripe_subscription_status, ['active', 'trialing', 'past_due'], true))) {
            return false;
        }

        $latest = $subs->sortByDesc('id')->first();

        return $latest->stripe_subscription_status === 'canceled'
            && ($latest->current_period_end === null || $latest->current_period_end->isPast());
    }

    /**
     * The feature keys an admin allows this business to use: every key when
     * unlimited access is granted, the feature package's list (see
     * featurePackage(): the tried package during a free trial) with
     * per-business overrides applied on top, or every key (unrestricted) when
     * no package has been assigned yet — preserving pre-package behavior.
     */
    public function effectiveFeatureKeys(): array
    {
        $catalog = array_keys(config('features.list', []));

        if ($this->has_unlimited_access) {
            return $catalog;
        }

        $base = $this->featurePackage();

        // Manual mode: no package, only the features an admin explicitly ticked.
        $allowed = $this->has_manual_features ? [] : ($base?->features ?? $catalog);

        $overrides = ($this->relationLoaded('featureOverrides') ? $this->featureOverrides : $this->featureOverrides()->get())
            ->pluck('enabled', 'feature_key');

        $result = collect($allowed)->reject(fn ($key) => $overrides->get($key) === false)->values();

        foreach ($overrides as $key => $enabled) {
            if ($enabled && ! $result->contains($key)) {
                $result->push($key);
            }
        }

        return $result->unique()->values()->all();
    }

    /** Logo URL for UI: uploaded file or shared placeholder graphic. */
    public function displayLogoUrl(): string
    {
        return $this->logoUrl() ?? self::defaultLogoPlaceholderUrl();
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function modifications(): HasMany
    {
        return $this->hasMany(Modification::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class)->orderBy('name');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('name');
    }

    public function productCategories(): HasMany
    {
        return $this->hasMany(ProductCategory::class)->orderBy('sort_order')->orderBy('name');
    }

    public function productBrands(): HasMany
    {
        return $this->hasMany(ProductBrand::class)->orderBy('name');
    }

    public function productCountries(): HasMany
    {
        return $this->hasMany(ProductCountry::class)->orderBy('name');
    }

    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('sort_order')->orderBy('name');
    }

    public function productBarcodeSheets(): HasMany
    {
        return $this->hasMany(ProductBarcodeSheet::class)->orderByDesc('created_at');
    }

    public function productDiscounts(): HasMany
    {
        return $this->hasMany(ProductDiscount::class)->orderByDesc('created_at');
    }

    public function saleCampaigns(): HasMany
    {
        return $this->hasMany(SaleCampaign::class)->orderByDesc('created_at');
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class)->orderBy('name');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(\Modules\Pos\Models\Sale::class);
    }

    public function saleReturns(): HasMany
    {
        return $this->hasMany(\Modules\Pos\Models\SaleReturn::class);
    }

    public function goodsReceiveNotes(): HasMany
    {
        return $this->hasMany(GoodsReceiveNote::class);
    }

    public function chequePayments(): HasMany
    {
        return $this->hasMany(\Modules\Purchase\Models\ChequePayment::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(\Modules\Sales\Models\Quotation::class);
    }

    public function crmLeads(): HasMany
    {
        return $this->hasMany(\Modules\CRM\Models\Lead::class);
    }

    public function crmProjects(): HasMany
    {
        return $this->hasMany(\Modules\CRM\Models\Project::class);
    }

    public function fileManagerFolders(): HasMany
    {
        return $this->hasMany(FileManagerFolder::class)->orderBy('name');
    }

    public function fileManagerFiles(): HasMany
    {
        return $this->hasMany(FileManagerFile::class)->orderByDesc('created_at');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class)->orderBy('full_name')->orderBy('id');
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class)->orderBy('name')->orderBy('id');
    }

    public function jobTitles(): HasMany
    {
        return $this->hasMany(JobTitle::class)->orderBy('name')->orderBy('id');
    }

    public function allowanceTypes(): HasMany
    {
        return $this->hasMany(AllowanceType::class)->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class)->orderByDesc('created_at');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class)->orderByDesc('work_date')->orderByDesc('id');
    }

    /** Grievances / HR issues logged against this business (internal inbox). */
    public function hrComplaints(): HasMany
    {
        return $this->hasMany(HrComplaint::class)->orderByDesc('created_at');
    }

    /** Company-wide public holidays for calendars and payroll (reference). */
    public function hrHolidays(): HasMany
    {
        return $this->hasMany(HrBusinessHoliday::class)->orderBy('holiday_date')->orderBy('id');
    }

    public function payrollRuleSets(): HasMany
    {
        return $this->hasMany(PayrollRuleSet::class)->orderByDesc('effective_from')->orderByDesc('id');
    }

    /** User-imported payroll preset definitions (JSON), scoped to this business. */
    public function payrollCustomTemplates(): HasMany
    {
        return $this->hasMany(PayrollCustomTemplate::class);
    }

    public function payrollCycles(): HasMany
    {
        return $this->hasMany(PayrollCycle::class)->orderByDesc('year')->orderByDesc('month')->orderByDesc('id');
    }

    public static function allForNavbar(?User $user): Collection
    {
        if (! $user) {
            return new Collection([]);
        }

        $owned = static::query()->where('user_id', $user->id)->pluck('id');

        $memberId = \Modules\Business\Models\BusinessMember::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->pluck('business_id');

        $ids = $owned->merge($memberId)->unique()->values();

        return static::query()->whereIn('id', $ids)->latest()->get();
    }

    /** Multi warehouse / branch mode enabled in business settings (default off). */
    public function multiWarehouseBranchEnabled(): bool
    {
        return (bool) get_settings('business.multi_warehouse_branch', false, $this);
    }

    /**
     * Business currently selected in the navbar (session), or latest as fallback.
     */
    public static function currentForNavbar(?User $user): ?static
    {
        if (! $user) {
            return null;
        }

        $selectedId = (int) session('selected_business_id');

        if ($selectedId !== 0) {
            $all  = static::allForNavbar($user);
            $match = $all->firstWhere('id', $selectedId);
            if ($match) {
                return $match;
            }
            session()->forget('selected_business_id');
        }

        $latest = static::allForNavbar($user)->first();
        if ($latest) {
            session(['selected_business_id' => $latest->id]);

            return $latest;
        }

        session()->forget('selected_business_id');

        return null;
    }
}
