<?php

namespace Modules\Service\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Business\Models\Business;

/**
 * A predefined kind of job (Laptop Repair, Phone Repair…): the details asked
 * at intake, the usual estimate and advance, and where the job starts and ends.
 */
class JobTemplate extends Model
{
    public const ADVANCE_NONE    = 'none';
    public const ADVANCE_FIXED   = 'fixed';
    public const ADVANCE_PERCENT = 'percent';

    protected $table = 'job_templates';

    protected $fillable = [
        'business_id',
        'name',
        'description',
        'fields',
        'estimate_min',
        'estimate_max',
        'advance_type',
        'advance_value',
        'default_cost',
        'default_price',
        'initial_status_id',
        'issue_status_id',
        'warranty_days',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'fields'        => 'array',
        'estimate_min'  => 'decimal:2',
        'estimate_max'  => 'decimal:2',
        'advance_value' => 'decimal:2',
        'default_cost'  => 'decimal:2',
        'default_price' => 'decimal:2',
        'warranty_days' => 'integer',
        'sort_order'    => 'integer',
        'is_active'     => 'boolean',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function initialStatus(): BelongsTo
    {
        return $this->belongsTo(JobStatus::class, 'initial_status_id');
    }

    public function issueStatus(): BelongsTo
    {
        return $this->belongsTo(JobStatus::class, 'issue_status_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(JobOrder::class, 'job_template_id');
    }

    /** Advance suggested at intake for the given estimate (the template's own estimate when null). */
    public function suggestedAdvance(?float $estimateMax = null): float
    {
        $value = (float) $this->advance_value;

        return match ($this->advance_type) {
            self::ADVANCE_FIXED   => round(max(0, $value), 2),
            self::ADVANCE_PERCENT => round(max(0, (float) ($estimateMax ?? $this->estimate_max ?? 0)) * min(100, max(0, $value)) / 100, 2),
            default               => 0.0,
        };
    }
}
