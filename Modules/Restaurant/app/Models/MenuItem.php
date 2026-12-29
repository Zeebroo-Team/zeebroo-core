<?php

namespace Modules\Restaurant\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Business\Models\Business;
use Modules\FileManager\Models\FileManagerFile;

class MenuItem extends Model
{
    protected $table = 'restaurant_menu_items';

    protected $fillable = [
        'business_id',
        'menu_category_id',
        'name',
        'description',
        'price',
        'wholesale_price',
        'service_prices',
        'image_path',
        'file_manager_file_id',
        'is_available',
        'sold_out_at',
        'sold_out_until',
        'prep_time_minutes',
        'dietary_tags',
        'option_groups',
        'combo_groups',
        'sort_order',
        'is_outsourced',
        'outsource_track_stock',
        'outsource_oversell',
        'send_to_kitchen',
        'outsource_expiry_days',
        'outsource_supplier_id',
        'outsource_low_stock',
        'outsource_cost',
    ];

    protected $casts = [
        'price'             => 'decimal:2',
        'wholesale_price'   => 'decimal:2',
        'service_prices'    => 'array', // {service id: {price, wholesale}}, see DeliveryServiceCatalog
        'is_available'      => 'boolean',
        'sold_out_at'       => 'datetime',
        'sold_out_until'    => 'datetime',
        'prep_time_minutes' => 'integer',
        'dietary_tags'      => 'array',
        'option_groups'     => 'array',
        'combo_groups'      => 'array',
        'sort_order'        => 'integer',
        // Bought ready made instead of cooked here, see OutsourceStockService
        'is_outsourced'         => 'boolean',
        'outsource_track_stock' => 'boolean',
        'outsource_oversell'    => 'boolean',
        'send_to_kitchen'       => 'boolean',
        'outsource_expiry_days' => 'integer',
        'outsource_low_stock'   => 'decimal:3',
        'outsource_stock'       => 'decimal:3',
        'outsource_cost'        => 'decimal:4',
    ];

    /** A combo / set meal: made of other dishes, one picked from each group. */
    public function isCombo(): bool
    {
        return ! empty($this->combo_groups);
    }

    /** Bought ready made, and every one is counted. A combo has no stock of its own. */
    public function tracksOutsourcedStock(): bool
    {
        return $this->is_outsourced && $this->outsource_track_stock && ! $this->isCombo();
    }

    /** Not on the Kitchen Display and no kitchen ticket. Only outsourced dishes can skip it. */
    public function skipsKitchen(): bool
    {
        return $this->is_outsourced && ! $this->send_to_kitchen && ! $this->isCombo();
    }

    public function scopeOutsourcedStock(Builder $query): Builder
    {
        return $query->where('is_outsourced', true)->where('outsource_track_stock', true)->whereNull('combo_groups');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(
            MenuCategory::class,
            'restaurant_menu_item_categories',
            'menu_item_id',
            'menu_category_id'
        )->orderBy('restaurant_menu_item_categories.sort_order')->orderBy('name');
    }

    public function imageFile(): BelongsTo
    {
        return $this->belongsTo(FileManagerFile::class, 'file_manager_file_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'menu_item_id');
    }

    public function ingredients(): BelongsToMany
    {
        return $this->belongsToMany(Ingredient::class, 'restaurant_recipe_ingredients', 'menu_item_id', 'ingredient_id')
            ->withPivot('quantity_required')
            ->withTimestamps();
    }

    /** Ran out for now. Not the same as is_available: a dish switched off is hidden. */
    public function isSoldOut(): bool
    {
        return $this->sold_out_at !== null && ($this->sold_out_until === null || $this->sold_out_until->isFuture());
    }

    public function scopeSoldOut(Builder $query): Builder
    {
        return $query->whereNotNull('sold_out_at')
            ->where(fn (Builder $q) => $q->whereNull('sold_out_until')->orWhere('sold_out_until', '>', now()));
    }

    public function prepLabel(): string
    {
        if (! $this->prep_time_minutes) {
            return '-';
        }

        $h = intdiv($this->prep_time_minutes, 60);
        $m = $this->prep_time_minutes % 60;

        return $h > 0 ? ($m > 0 ? "{$h}h {$m}m" : "{$h}h") : "{$m}m";
    }
}
