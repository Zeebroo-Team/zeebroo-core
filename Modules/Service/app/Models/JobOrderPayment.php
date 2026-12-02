<?php

namespace Modules\Service\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Account\Models\Account;
use Modules\Transaction\Models\LedgerTransaction;

/**
 * An advance taken for a job, or money given back (cancelled job, or an
 * advance larger than the final bill). Not a sale: the job's income is
 * counted once, on the hand-over sale.
 */
class JobOrderPayment extends Model
{
    public const TYPE_ADVANCE = 'advance';
    public const TYPE_REFUND  = 'refund';

    protected $table = 'job_order_payments';

    protected $fillable = [
        'business_id',
        'job_order_id',
        'type',
        'amount',
        'payment_method',
        'credit_account_id',
        'pos_sale_id',
        'user_id',
        'note',
        'paid_at',
    ];

    protected $casts = [
        'amount'  => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class, 'job_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creditAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'credit_account_id');
    }

    public function ledgerTransactions(): MorphMany
    {
        return $this->morphMany(LedgerTransaction::class, 'transactionable');
    }

    /** Signed amount: + for an advance, - for a refund. */
    public function signedAmount(): float
    {
        return $this->type === self::TYPE_REFUND ? -(float) $this->amount : (float) $this->amount;
    }
}
