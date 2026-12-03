<?php

namespace Modules\Service\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Business\Models\Branch;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Customer;
use Modules\Pos\Models\Sale;

/**
 * One device / piece of work taken in from a customer.
 */
class JobOrder extends Model
{
    protected $table = 'job_orders';

    protected $fillable = [
        'business_id',
        'branch_id',
        'job_template_id',
        'job_status_id',
        'pos_customer_id',
        'sequence',
        'job_number',
        'offline_ref',
        'customer_name',
        'customer_phone',
        'customer_email',
        'title',
        'field_values',
        'problem',
        'remark',
        'notes',
        'estimate_min',
        'estimate_max',
        'advance_amount',
        'cost_amount',
        'selling_price',
        'warranty_days',
        'received_at',
        'promised_at',
        'completed_at',
        'issued_at',
        'pos_sale_id',
        'user_id',
    ];

    protected $casts = [
        'field_values'   => 'array',
        'sequence'       => 'integer',
        'estimate_min'   => 'decimal:2',
        'estimate_max'   => 'decimal:2',
        'advance_amount' => 'decimal:2',
        'cost_amount'    => 'decimal:2',
        'selling_price'  => 'decimal:2',
        'warranty_days'  => 'integer',
        'received_at'    => 'datetime',
        'promised_at'    => 'datetime',
        'completed_at'   => 'datetime',
        'issued_at'      => 'datetime',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(JobTemplate::class, 'job_template_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(JobStatus::class, 'job_status_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'pos_customer_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'pos_sale_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(JobOrderPayment::class)->orderBy('paid_at')->orderBy('id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JobOrderLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(JobStatusLog::class)->orderBy('created_at')->orderBy('id');
    }

    public function isIssued(): bool
    {
        return $this->pos_sale_id !== null;
    }

    /** What the customer still owes on hand-over (selling price less the advance held). */
    public function balanceDue(): ?float
    {
        if ($this->selling_price === null) {
            return null;
        }

        return round((float) $this->selling_price - (float) $this->advance_amount, 2);
    }
}
