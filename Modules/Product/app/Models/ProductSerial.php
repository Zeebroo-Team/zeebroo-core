<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Business\Models\Branch;
use Modules\Pos\Models\SaleItem;
use Modules\Sales\Models\Invoice;

/**
 * One serial-numbered unit of a serial-tracked product. See ProductSerialService.
 */
class ProductSerial extends Model
{
    public const STATUS_IN_STOCK   = 'in_stock';
    public const STATUS_SOLD       = 'sold';
    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_LABELS = [
        self::STATUS_IN_STOCK   => 'In stock',
        self::STATUS_SOLD       => 'Sold',
        self::STATUS_IN_TRANSIT => 'In transit',
    ];

    protected $fillable = [
        'business_id',
        'product_id',
        'branch_id',
        'serial_number',
        'status',
        'source',
        'product_stock_layer_id',
        'goods_receive_note_item_id',
        'stock_transfer_line_id',
        'pos_sale_item_id',
        'invoice_id',
        'sold_at',
    ];

    protected function casts(): array
    {
        return [
            'sold_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function stockLayer(): BelongsTo
    {
        return $this->belongsTo(ProductStockLayer::class, 'product_stock_layer_id');
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'pos_sale_item_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }
}
