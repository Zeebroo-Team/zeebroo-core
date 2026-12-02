<?php

namespace Modules\Service\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Business\Models\Business;

/**
 * One step of a business's job workflow (Received, In Repair, Ready, Delivered…).
 * Behaviour is driven by the flags, never by the name.
 */
class JobStatus extends Model
{
    protected $table = 'job_statuses';

    protected $fillable = [
        'business_id',
        'name',
        'color',
        'sort_order',
        'is_initial',
        'can_issue',
        'is_closed',
        'is_cancelled',
        'is_active',
    ];

    protected $casts = [
        'sort_order'   => 'integer',
        'is_initial'   => 'boolean',
        'can_issue'    => 'boolean',
        'is_closed'    => 'boolean',
        'is_cancelled' => 'boolean',
        'is_active'    => 'boolean',
    ];

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(JobOrder::class, 'job_status_id');
    }
}
