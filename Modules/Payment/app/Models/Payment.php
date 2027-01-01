<?php

namespace Modules\Payment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Business\Models\Business;
use Modules\Package\Models\Package;

class Payment extends Model
{
    public const TYPE_SUBSCRIPTION = 'subscription';
    public const TYPE_FREE = 'free';
    /** Zero-amount record of a free-trial start; current_period_end holds the trial end. */
    public const TYPE_TRIAL = 'trial';
    /** One-off charge for extra user seats beyond the package's max_users (see ExtraUserPurchaseService). */
    public const TYPE_EXTRA_USERS = 'extra_users';

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_REFUNDED = 'refunded';

    /**
     * Days a pending/failed subscription payment may go unsettled before access
     * is locked — the business's admin-set override, else config('subscription.grace_period_days').
     */
    public static function gracePeriodDaysFor(?Business $business): int
    {
        return $business?->paymentGraceDays() ?? (int) config('subscription.grace_period_days', 2);
    }

    /** Deadline for a payment whose grace period starts now. */
    public static function dueAtFor(?Business $business): \Illuminate\Support\Carbon
    {
        return now()->addDays(self::gracePeriodDaysFor($business));
    }

    protected $fillable = [
        'business_id',
        'user_id',
        'package_id',
        'payment_type',
        'payment_status',
        'billing_cycle',
        'platform',
        'gateway',
        'amount',
        'currency',
        'stripe_customer_id',
        'stripe_checkout_session_id',
        'stripe_subscription_id',
        'stripe_payment_intent_id',
        'stripe_invoice_id',
        'stripe_subscription_status',
        'current_period_end',
        'cancel_at_period_end',
        'paid_at',
        'failure_reason',
        'due_at',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'current_period_end' => 'datetime',
        'cancel_at_period_end' => 'boolean',
        'due_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function isSucceeded(): bool
    {
        return $this->payment_status === self::STATUS_SUCCEEDED;
    }

    public function isOverdue(): bool
    {
        return $this->due_at !== null && $this->due_at->isPast();
    }

    public function isExtraUsers(): bool
    {
        return $this->payment_type === self::TYPE_EXTRA_USERS;
    }

    /**
     * A checkout started from the "Choose your plan" page (trial → paid plan).
     * The business keeps its current package until this row succeeds, and the
     * row never carries a due_at, so abandoning it never locks the business.
     */
    public function isPlanChange(): bool
    {
        return (bool) (($this->metadata ?? [])['plan_change'] ?? false);
    }

    /**
     * An unpaid first bill the owner walked away from by choosing another plan
     * or the free trial. It is also marked as a plan change, so nothing is owed,
     * and if Stripe still confirms it the business moves to the plan it paid for.
     */
    public function isSuperseded(): bool
    {
        return (bool) (($this->metadata ?? [])['superseded'] ?? false);
    }

    /**
     * What this payment paid for, line by line — shared by the billing screen
     * and the PDF receipt. Extra-user purchases and renewals that include extra
     * users carry their breakdown in metadata; anything else is one plan line.
     *
     * @return list<array{description: string, quantity: int, unit_price: float, amount: float}>
     */
    public function lineItems(): array
    {
        $meta = $this->metadata ?? [];
        $plan = $this->package?->name ?? 'Subscription';

        if ($this->isExtraUsers()) {
            $qty = max(1, (int) ($meta['quantity'] ?? 1));
            $unit = (float) ($meta['unit_price'] ?? ((float) $this->amount / $qty));

            return [[
                'description' => 'Extra users — '.$plan.' plan',
                'quantity' => $qty,
                'unit_price' => $unit,
                'amount' => (float) $this->amount,
            ]];
        }

        $seats = (int) ($meta['extra_users'] ?? 0);
        $unit = (float) ($meta['extra_user_price'] ?? 0);
        if ($this->payment_type === self::TYPE_SUBSCRIPTION && $seats > 0 && $unit > 0) {
            $extra = round($seats * $unit, 2);
            $base = round((float) $this->amount - $extra, 2);

            return [
                ['description' => $plan.' plan', 'quantity' => 1, 'unit_price' => $base, 'amount' => $base],
                ['description' => 'Extra users', 'quantity' => $seats, 'unit_price' => $unit, 'amount' => $extra],
            ];
        }

        return [[
            'description' => $plan.' plan',
            'quantity' => 1,
            'unit_price' => (float) $this->amount,
            'amount' => (float) $this->amount,
        ]];
    }

    public function currencySymbol(): string
    {
        return match (strtoupper($this->currency ?? 'USD')) {
            'USD'   => '$',
            'LKR'   => 'Rs.',
            default => strtoupper($this->currency ?? 'USD') . ' ',
        };
    }
}
