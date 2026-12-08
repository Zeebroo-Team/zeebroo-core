<?php

namespace Modules\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One installment of a plan: due date, amount and how much of it is paid. */
class InstallmentScheduleRow extends Model
{
    protected $table = 'pos_installment_schedules';

    protected $fillable = [
        'pos_installment_plan_id',
        'no',
        'due_date',
        'principal',
        'interest',
        'amount',
        'paid_amount',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'no'          => 'integer',
            'due_date'    => 'date',
            'principal'   => 'decimal:2',
            'interest'    => 'decimal:2',
            'amount'      => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'paid_at'     => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class, 'pos_installment_plan_id');
    }

    public function left(): float
    {
        return round(max(0.0, (float) $this->amount - (float) $this->paid_amount), 2);
    }
}
