<?php

namespace Modules\Pos\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;

/**
 * A product sold on an installment plan at the POS (see PosInstallmentService).
 * The sale is a normal Sale with payment_method "installment"; this keeps the
 * plan, the schedule, the payments and the customer's answers.
 */
class InstallmentPlan extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'pos_installment_plans';

    protected $fillable = [
        'business_id',
        'branch_id',
        'pos_sale_id',
        'pos_customer_id',
        'product_id',
        'user_id',
        'plan_number',
        'client_uuid',
        'product_name',
        'product_sku',
        'frequency',
        'installments',
        'price',
        'down_payment',
        'financed',
        'interest_total',
        'total_payable',
        'per_installment',
        'amount_paid',
        'first_due_date',
        'status',
        'settings',
        'customer_details',
        'notes',
        'completed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'installments'     => 'integer',
            'price'            => 'decimal:2',
            'down_payment'     => 'decimal:2',
            'financed'         => 'decimal:2',
            'interest_total'   => 'decimal:2',
            'total_payable'    => 'decimal:2',
            'per_installment'  => 'decimal:2',
            'amount_paid'      => 'decimal:2',
            'first_due_date'   => 'date',
            'settings'         => 'array',
            'customer_details' => 'array',
            'completed_at'     => 'datetime',
            'cancelled_at'     => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'pos_sale_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'pos_customer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedule(): HasMany
    {
        return $this->hasMany(InstallmentScheduleRow::class, 'pos_installment_plan_id')->orderBy('no');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InstallmentPayment::class, 'pos_installment_plan_id')->orderBy('paid_at')->orderBy('id');
    }

    /** What the customer still owes. */
    public function balance(): float
    {
        return round(max(0.0, (float) $this->total_payable - (float) $this->amount_paid), 2);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
