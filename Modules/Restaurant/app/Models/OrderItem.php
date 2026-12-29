<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Product\Models\Product;

class OrderItem extends Model
{
    protected $table = 'restaurant_order_items';

    protected $fillable = [
        'order_id',
        'menu_item_id',
        'product_id',
        'stock_allocations',
        'name',
        'quantity',
        'unit_price',
        'food_cost',
        'notes',
        'options',
        'status',
        'combo_parent_id',
        'no_kitchen',
        'outsource_batches',
    ];

    protected $casts = [
        'quantity'   => 'integer',
        'unit_price' => 'decimal:2',
        'food_cost'  => 'decimal:4',
        'stock_allocations' => 'array',
        'options'           => 'array',
        'no_kitchen'        => 'boolean', // an outsourced dish the kitchen never sees
        'outsource_batches' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /** The dishes of a combo line (their own lines, at no price). */
    public function comboItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(self::class, 'combo_parent_id');
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'menu_item_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** "Large, Extra cheese" - the picked options, or '' when none. */
    public function optionsLabel(): string
    {
        return implode(', ', array_map(fn ($o) => (string) ($o['name'] ?? ''), $this->options ?? []));
    }

    /** Name with its options, for the sale and receipts: "Pizza (Large, Extra cheese)". */
    public function displayName(): string
    {
        $opts = $this->optionsLabel();

        return $opts === '' ? $this->name : "{$this->name} ({$opts})";
    }

    public function lineTotal(): float
    {
        return round((float) $this->unit_price * $this->quantity, 2);
    }
}
