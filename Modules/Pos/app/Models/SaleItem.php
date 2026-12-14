<?php

namespace Modules\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductStockLayer;
use Modules\Service\Models\JobOrder;
use Modules\Service\Models\ServiceItem;

class SaleItem extends Model
{
    protected $table = 'pos_sale_items';

    protected $fillable = [
        'pos_sale_id',
        'product_id',
        'service_item_id',
        'job_order_id',
        'product_stock_layer_id',
        'product_name',
        'sku',
        'selling_unit_label',
        'selling_unit_factor',
        'quantity',
        'unit_cost',
        'discount_amount',
        'unit_sell_price',
        'line_total',
        'sort_order',
        'warranty_type',
        'warranty_days',
        'warranty_expires_at',
        'custom_requirement_values',
        'serial_number',
        'serial_conflict',
    ];

    protected function casts(): array
    {
        return [
            'quantity'                   => 'decimal:3',
            'unit_cost'                  => 'decimal:2',
            'discount_amount'            => 'decimal:2',
            'unit_sell_price'            => 'decimal:2',
            'line_total'                 => 'decimal:2',
            'sort_order'                 => 'integer',
            'warranty_days'              => 'integer',
            'warranty_expires_at'        => 'date',
            'custom_requirement_values'  => 'array',
            'serial_conflict'            => 'boolean',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'pos_sale_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function stockLayer(): BelongsTo
    {
        return $this->belongsTo(ProductStockLayer::class, 'product_stock_layer_id');
    }

    public function serviceItem(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class);
    }

    /** A repair job handed back on this line. */
    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class, 'job_order_id');
    }

    public function productRental(): HasOne
    {
        return $this->hasOne(ProductRental::class, 'pos_sale_item_id');
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(CustomerSubscription::class, 'pos_sale_item_id');
    }
}
