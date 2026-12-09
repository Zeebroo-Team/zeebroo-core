<?php

namespace Modules\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Business\Models\Business;

/**
 * A form designed in the desktop Custom Form Manager (installment application,
 * guarantor details, repair job intake...). The layout lives in `sections`:
 * a list of sections, each with its fields. See PosCustomFormService for the shape.
 */
class CustomForm extends Model
{
    protected $table = 'pos_custom_forms';

    protected $fillable = [
        'business_id',
        'name',
        'description',
        'purpose',
        'preset_key',
        'is_default',
        'is_active',
        'settings',
        'sections',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'settings' => 'array',
            'sections' => 'array',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
