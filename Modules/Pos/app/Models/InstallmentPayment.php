<?php

namespace Modules\Pos\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money taken for an installment plan: the down payment, or a later payment. */
class InstallmentPayment extends Model
{
    public const KIND_DOWN_PAYMENT = 'down_payment';

    public const KIND_INSTALLMENT = 'installment';

    protected $table = 'pos_installment_payments';

    protected $fillable = [
        'business_id',
        'pos_installment_plan_id',
        'user_id',
        'receipt_number',
        'client_uuid',
        'kind',
        'amount',
        'payment_method',
        'amount_tendered',
        'change_amount',
        'balance_after',
        'allocations',
        'notes',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount'          => 'decimal:2',
            'amount_tendered' => 'decimal:2',
            'change_amount'   => 'decimal:2',
            'balance_after'   => 'decimal:2',
            'allocations'     => 'array',
            'paid_at'         => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class, 'pos_installment_plan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
