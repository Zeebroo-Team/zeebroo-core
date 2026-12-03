<?php

namespace Modules\Service\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\Models\Product;

/**
 * One billed line of a job: a job type, a part from stock or a typed line.
 */
class JobOrderLine extends Model
{
    public const TYPE_JOB_TYPE = 'job_type';
    public const TYPE_PRODUCT  = 'product';
    public const TYPE_MANUAL   = 'manual';

    public const TYPES = [self::TYPE_JOB_TYPE, self::TYPE_PRODUCT, self::TYPE_MANUAL];

    protected $table = 'job_order_lines';

    protected $fillable = [
        'business_id',
        'job_order_id',
        'uid',
        'line_type',
        'job_template_id',
        'product_id',
        'description',
        'quantity',
        'unit_price',
        'discount_percent',
        'is_free',
        'line_total',
        'unit_cost',
        'warranty',
        'take_stock_now',
        'stock_allocations',
        'sort_order',
    ];

    protected $casts = [
        'quantity'          => 'decimal:3',
        'unit_price'        => 'decimal:2',
        'discount_percent'  => 'decimal:2',
        'is_free'           => 'boolean',
        'take_stock_now'    => 'boolean',
        'line_total'        => 'decimal:2',
        'unit_cost'         => 'decimal:2',
        'stock_allocations' => 'array',
        'sort_order'        => 'integer',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class, 'job_order_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(JobTemplate::class, 'job_template_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isProduct(): bool
    {
        return $this->line_type === self::TYPE_PRODUCT;
    }

    /** A part whose stock has been taken (and is held by the job). */
    public function holdsStock(): bool
    {
        return $this->isProduct() && $this->stock_allocations !== null;
    }
}
