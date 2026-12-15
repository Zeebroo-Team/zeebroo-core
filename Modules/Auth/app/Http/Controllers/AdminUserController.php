<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Auth\Services\UserManagementService;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessInvitation;
use Modules\Business\Models\BusinessMember;
use Modules\Business\Models\BusinessRole;
use Modules\CRM\Models\Project as CrmProject;
use Modules\FileManager\Models\FileManagerFile;
use Modules\Package\Models\Package;
use Modules\Payment\Models\Payment as PaymentModel;
use Modules\Pos\Models\Customer;
use Modules\Pos\Models\Sale;
use Modules\Purchase\Models\Purchase;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\Quotation;
use Spatie\Permission\Models\Role;

class AdminUserController extends Controller
{
    public function __construct(private readonly UserManagementService $users) {}

    public function index(Request $request): View
    {
        return view('auth::admin.users.index', [
            'users' => $this->users->paginate(20, $request->only(['search', 'role', 'status', 'package', 'owns', 'from', 'to', 'sort'])),
            'roles' => Role::orderBy('name')->pluck('name'),
            'packages' => Package::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'featureCatalog' => config('features.list', []),
            'defaultGraceDays' => (int) config('subscription.grace_period_days', 2),
        ]);
    }

    public function show(User $user): View
    {
        $user->load([
            'roles',
            'businesses' => fn ($query) => $query->orderByDesc('created_at'),
            'businesses.branches',
            'businesses.members' => fn ($query) => $query->orderBy('created_at'),
            'businesses.members.user',
            'businesses.payments' => fn ($query) => $query->orderByDesc('created_at'),
            'businesses.payments.package',
            'accounts' => fn ($query) => $query->orderByDesc('created_at'),
            'accounts.business',
            'accounts.warehouse',
            'accounts.bank',
            'accounts.bankType',
            'hrEmployees.business',
            'appConnections' => fn ($query) => $query->orderByDesc('created_at'),
        ]);

        $businessStats = $user->businesses->mapWithKeys(
            fn (Business $business) => [$business->id => $this->businessStats($business)]
        );

        $lastSeenAt = DB::table('sessions')->where('user_id', $user->id)->max('last_activity');

        $memberships = BusinessMember::query()
            ->where('user_id', $user->id)
            ->with('business')
            ->orderByDesc('created_at')
            ->get();

        $platformActivity = UserActivityLog::query()
            ->where('user_id', $user->id)
            ->latest('created_at')
            ->paginate(15, ['*'], 'platform_page')
            ->withQueryString();

        $registeredPlatform = UserActivityLog::query()
            ->where('user_id', $user->id)
            ->where('event', UserActivityLog::EVENT_REGISTER)
            ->orderBy('created_at')
            ->value('platform');

        $webLastActive = UserActivityLog::query()
            ->where('user_id', $user->id)
            ->where('platform', UserActivityLog::PLATFORM_WEB)
            ->max('created_at');
        $desktopLastActive = UserActivityLog::query()
            ->where('user_id', $user->id)
            ->where('platform', UserActivityLog::PLATFORM_DESKTOP)
            ->max('created_at');

        $lastActiveByPlatform = [
            UserActivityLog::PLATFORM_WEB => $webLastActive ? Carbon::parse($webLastActive) : null,
            UserActivityLog::PLATFORM_DESKTOP => $desktopLastActive ? Carbon::parse($desktopLastActive) : null,
        ];
        // Web sessions also update on every request (not just login), so it's a more
        // current signal than the login log alone — take whichever is more recent.
        if ($lastSeenAt && (! $lastActiveByPlatform[UserActivityLog::PLATFORM_WEB] || Carbon::createFromTimestamp($lastSeenAt)->gt($lastActiveByPlatform[UserActivityLog::PLATFORM_WEB]))) {
            $lastActiveByPlatform[UserActivityLog::PLATFORM_WEB] = Carbon::createFromTimestamp($lastSeenAt);
        }

        // Who else uses each business: members (joined) + invitations not accepted yet.
        $businessIds = $user->businesses->pluck('id');
        $pendingInvites = BusinessInvitation::query()
            ->whereIn('business_id', $businessIds)
            ->where('status', BusinessInvitation::STATUS_PENDING)
            ->latest()
            ->get()
            ->groupBy('business_id');
        $roleNames = BusinessRole::query()
            ->whereIn('business_id', $businessIds)
            ->get(['business_id', 'slug', 'name'])
            ->groupBy('business_id')
            ->map(fn ($roles) => $roles->pluck('name', 'slug'));

        return view('auth::admin.users.show', [
            'user' => $user,
            'pendingInvites' => $pendingInvites,
            'roleNames' => $roleNames,
            'businessStats' => $businessStats,
            'recentActivity' => $this->recentActivity($user, $businessStats),
            'lastSeenAt' => $lastSeenAt ? Carbon::createFromTimestamp($lastSeenAt) : null,
            'memberships' => $memberships,
            'platformActivity' => $platformActivity,
            'registeredPlatform' => $registeredPlatform,
            'lastActiveByPlatform' => $lastActiveByPlatform,
        ]);
    }

    /**
     * Most recent completed sales and received purchases across all of the user's
     * businesses, merged and sorted by date, for a quick "what have they been doing" glance.
     */
    private function recentActivity(User $user, Collection $businessStats): Collection
    {
        $businessIds = $user->businesses->pluck('id');
        $businessNames = $user->businesses->pluck('name', 'id');

        if ($businessIds->isEmpty()) {
            return collect();
        }

        $recentSales = Sale::query()
            ->whereIn('business_id', $businessIds)
            ->where('status', Sale::STATUS_COMPLETED)
            ->latest('sold_at')
            ->limit(5)
            ->get(['id', 'business_id', 'sale_number', 'total', 'sold_at']);

        $recentPurchases = Purchase::query()
            ->whereIn('business_id', $businessIds)
            ->where('status', Purchase::STATUS_RECEIVED)
            ->latest('purchase_date')
            ->limit(5)
            ->get(['id', 'business_id', 'po_number', 'total', 'purchase_date']);

        $activity = collect();

        foreach ($recentSales as $sale) {
            $activity->push([
                'type' => 'sale',
                'label' => 'Sale '.$sale->sale_number,
                'business' => $businessNames[$sale->business_id] ?? '—',
                'currency' => $businessStats[$sale->business_id]['currency'] ?? 'LKR',
                'amount' => (float) $sale->total,
                'date' => $sale->sold_at,
            ]);
        }

        foreach ($recentPurchases as $purchase) {
            $activity->push([
                'type' => 'purchase',
                'label' => 'Purchase '.$purchase->po_number,
                'business' => $businessNames[$purchase->business_id] ?? '—',
                'currency' => $businessStats[$purchase->business_id]['currency'] ?? 'LKR',
                'amount' => (float) $purchase->total,
                'date' => $purchase->purchase_date,
            ]);
        }

        return $activity->sortByDesc('date')->take(8)->values();
    }

    /**
     * Overview / sales-purchases / HR / CRM analysis for one business, computed via
     * aggregate queries so we never load a business's full product/sale/etc. tables.
     */
    private function businessStats(Business $business): array
    {
        $stockValue = (float) ($business->products()
            ->where('is_active', true)
            ->selectRaw('COALESCE(SUM(stock_quantity * cost_price), 0) as total')
            ->value('total') ?? 0);

        $leads = $business->crmLeads();

        return [
            'currency' => (string) (get_settings('business.currency', '', $business) ?: 'LKR'),
            // Package user limit, extra users bought and the monthly total (same numbers as the customer's Billing screen)
            'seats' => app(\Modules\Payment\Services\AdminUserSeatOverviewService::class)->forBusiness($business),
            'overview' => [
                'products_total' => $business->products()->count(),
                'products_active' => $business->products()->where('is_active', true)->count(),
                'stock_value' => $stockValue,
                'suppliers_count' => $business->suppliers()->count(),
                'customers_count' => Customer::where('business_id', $business->id)->count(),
                'branches_count' => $business->branches->count(),
                'storage_human' => $this->formatBytes(
                    (int) FileManagerFile::where('business_id', $business->id)->sum('size_bytes')
                ),
            ],
            'sales_purchases' => [
                'sales_count' => $business->sales()->where('status', Sale::STATUS_COMPLETED)->count(),
                'sales_total' => (float) $business->sales()->where('status', Sale::STATUS_COMPLETED)->sum('total'),
                'purchases_count' => $business->purchases()->where('status', Purchase::STATUS_RECEIVED)->count(),
                'purchases_total' => (float) $business->purchases()->where('status', Purchase::STATUS_RECEIVED)->sum('total'),
            ],
            'hr' => [
                'employees_count' => $business->employees()->count(),
                'departments_count' => $business->departments()->count(),
            ],
            'crm' => [
                'leads_count' => (clone $leads)->count(),
                'leads_won' => (clone $leads)->whereHas('stage', fn ($q) => $q->where('is_won', true))->count(),
                'leads_lost' => (clone $leads)->whereHas('stage', fn ($q) => $q->where('is_lost', true))->count(),
                'leads_value' => (float) (clone $leads)->sum('estimated_value'),
                'projects_count' => $business->crmProjects()->count(),
                'projects_active' => $business->crmProjects()->where('status', CrmProject::STATUS_ACTIVE)->count(),
            ],
            'quotes_invoices' => [
                'quotations_count' => $business->quotations()->count(),
                'quotations_accepted' => $business->quotations()->where('status', Quotation::STATUS_ACCEPTED)->count(),
                'invoices_count' => Invoice::where('business_id', $business->id)->count(),
                'invoices_paid_total' => (float) Invoice::where('business_id', $business->id)->where('status', Invoice::STATUS_PAID)->sum('total'),
                'invoices_outstanding_total' => (float) Invoice::where('business_id', $business->id)
                    ->whereIn('status', [Invoice::STATUS_SENT, Invoice::STATUS_OVERDUE])
                    ->sum('total'),
            ],
            'payments' => [
                'count' => $business->payments->count(),
                // Payments are charged in the gateway's currency (Stripe = USD), which can
                // differ from the business's local operating currency above — group by the
                // payment's own currency instead of mislabeling totals with the wrong one.
                'succeeded_totals' => $business->payments
                    ->where('payment_status', PaymentModel::STATUS_SUCCEEDED)
                    ->groupBy(fn (PaymentModel $payment) => strtoupper($payment->currency))
                    ->map(fn ($group) => (float) $group->sum('amount')),
                'active_subscription' => $business->payments->firstWhere('stripe_subscription_status', 'active') !== null,
                'items' => $business->payments->map(fn (PaymentModel $payment) => [
                    'id' => $payment->id,
                    'package' => $payment->package?->name ?: '—',
                    'payment_type' => $payment->payment_type,
                    'payment_status' => $payment->payment_status,
                    'billing_cycle' => $payment->billing_cycle,
                    'gateway' => $payment->gateway,
                    'amount' => (float) $payment->amount,
                    'currency' => strtoupper($payment->currency),
                    'stripe_customer_id' => $payment->stripe_customer_id,
                    'stripe_checkout_session_id' => $payment->stripe_checkout_session_id,
                    'stripe_subscription_id' => $payment->stripe_subscription_id,
                    'stripe_payment_intent_id' => $payment->stripe_payment_intent_id,
                    'stripe_invoice_id' => $payment->stripe_invoice_id,
                    'stripe_subscription_status' => $payment->stripe_subscription_status,
                    'paid_at' => $payment->paid_at?->format('d M Y, H:i:s'),
                    'failure_reason' => $payment->failure_reason,
                    'metadata' => $payment->metadata,
                    'created_at' => $payment->created_at?->format('d M Y, H:i:s'),
                ])->values(),
            ],
        ];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }
        if ($bytes < 1024 * 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1).' MB';
        }

        return number_format($bytes / (1024 * 1024 * 1024), 2).' GB';
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
        ]);

        $this->users->create($validated);

        return redirect()->route('admin.users.index')->with('status', __('User created.'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],        ]);

        if ((int) $user->id === (int) $request->user()->id && $validated['role'] !== 'admin') {
            return redirect()->route('admin.users.index')->withErrors([
                'role' => __('You cannot remove your own admin role.'),
            ]);
        }

        if ($this->users->wouldRemoveLastAdmin($user, $validated['role'])) {
            return redirect()->route('admin.users.index')->withErrors([
                'role' => __('Cannot remove the last remaining admin.'),
            ]);
        }

        $this->users->update($user, $validated);

        return redirect()->route('admin.users.index')->with('status', __('User updated.'));
    }

    /**
     * Name / email / password edit from the user detail page. Role is left alone
     * (that stays on the users list), and we come back to the detail page.
     */
    public function updateAccount(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validateWithBag('account', [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $this->users->updateAccount($user, $validated);

        $message = ! empty($validated['password'])
            ? __('Account details and password updated.')
            : __('Account details updated.');

        return redirect()->route('admin.users.show', $user)->with('status', $message);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ((int) $user->id === (int) $request->user()->id) {
            return redirect()->route('admin.users.index')->withErrors([
                'delete' => __('You cannot delete your own account.'),
            ]);
        }

        // Owners' businesses/accounts cascade away with them, so that path needs the admin
        // to retype the user's email — a plain click is not enough for that much data.
        $withOwnedData = $request->boolean('with_owned_data')
            && strcasecmp(trim((string) $request->input('confirm_email')), (string) $user->email) === 0;

        if ($request->boolean('with_owned_data') && ! $withOwnedData) {
            return redirect()->route('admin.users.index')->withErrors([
                'delete' => __('The email you typed did not match. Nothing was deleted.'),
            ]);
        }

        if ($reason = $this->users->undeletableReason($user, $withOwnedData)) {
            return redirect()->route('admin.users.index')->withErrors(['delete' => $reason]);
        }

        $this->users->delete($user);

        return redirect()->route('admin.users.index')->with('status', __('User deleted.'));
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        if ((int) $user->id === (int) $request->user()->id) {
            return redirect()->route('admin.users.index')->withErrors([
                'status' => __('You cannot disable your own account.'),
            ]);
        }

        if ($user->is_active && ($reason = $this->users->cannotDeactivateReason($user))) {
            return redirect()->route('admin.users.index')->withErrors(['status' => $reason]);
        }

        $updated = $this->users->toggleActive($user);

        return redirect()->route('admin.users.index')->with('status', $updated->is_active
            ? __('User account enabled.')
            : __('User account disabled. They have been signed out and can no longer log in.'));
    }
}
