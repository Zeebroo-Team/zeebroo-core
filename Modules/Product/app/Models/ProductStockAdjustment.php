<?php

namespace Modules\Product\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductStockAdjustment extends Model
{
    public const SOURCE_PRODUCT_EDIT = 'product_edit';

    public const SOURCE_STOCK_AUDIT = 'stock_audit';

    protected $fillable = [
        'business_id',
        'product_id',
        'branch_id',
        'user_id',
        'source',
        'stock_audit_id',
        'quantity_before',
        'quantity_after',
        'quantity_change',
        'reason',
        'layer_changes',
    ];

    protected function casts(): array
    {
        return [
            'quantity_before' => 'decimal:3',
            'quantity_after' => 'decimal:3',
            'quantity_change' => 'decimal:3',
            'layer_changes' => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
