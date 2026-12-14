<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Business\Models\Branch;
use Modules\Business\Models\Business;
use Modules\FileManager\Models\FileManagerFile;
use Modules\Product\Models\ProductSellingUnit;
use Modules\Product\Models\ProductStockLayer;

class Product extends Model
{
    protected $fillable = [
        'business_id',
        'branch_id',
        'file_manager_file_id',
        'product_unit_id',
        'name',
        'sku',
        'model_no',
        'size',
        'origin_country_id',
        'manufacture_country_id',
        'mfg_date',
        'exp_date',
        'description',
        'tags',
        'unit',
        'unit_price',
        'cost_price',
        'wholesale_price',
        'stock_quantity',
        'is_active',
        'is_bundle',
        'has_warranty',
        'warranty_duration',
        'track_expiry',
        'courier_delivery',
        'delivery_methods',
        'loyalty_redeemable',
        'loyalty_price',
        'loyalty_wholesale_price',
        'loyalty_offer_type',
        'loyalty_offer_value',
        'is_customer_required',
        'is_rental',
        'rental_daily_rate',
        'rental_max_days',
        'rental_late_fee_multiplier',
        'rental_needs_cleaning',
        'is_subscription',
        'subscription_recurring_period',
        'subscription_free_trial',
        'item_wise_tax',
        'item_wise_discount',
        'is_dynamic_pricing',
        'dynamic_price_qty_linked',
        'is_changeable_price',
        'is_installment',
        'installment_settings',
        'track_serial',
        'parent_product_id',
        'has_variants',
        'variant_label',
        'variant_attribute_ids',
    ];

    protected function casts(): array
    {
        return [
            'unit_price'                 => 'decimal:2',
            'cost_price'                 => 'decimal:2',
            'wholesale_price'            => 'decimal:2',
            'stock_quantity'             => 'decimal:3',
            'mfg_date'                   => 'date:Y-m-d',
            'exp_date'                   => 'date:Y-m-d',
            'tags'                       => 'array',
            'is_active'                  => 'boolean',
            'is_bundle'                  => 'boolean',
            'has_warranty'               => 'boolean',
            'track_expiry'               => 'boolean',
            'courier_delivery'           => 'boolean',
            'delivery_methods'           => 'array',
            'loyalty_redeemable'         => 'boolean',
            'loyalty_price'              => 'decimal:2',
            'loyalty_wholesale_price'    => 'decimal:2',
            'loyalty_offer_value'        => 'decimal:2',
            'is_customer_required'       => 'boolean',
            'is_rental'                  => 'boolean',
            'rental_daily_rate'          => 'decimal:2',
            'rental_max_days'            => 'integer',
            'rental_late_fee_multiplier' => 'decimal:2',
            'rental_needs_cleaning'      => 'boolean',
            'is_subscription'            => 'boolean',
            'subscription_free_trial'    => 'boolean',
            'item_wise_tax'              => 'boolean',
            'item_wise_discount'         => 'boolean',
            'is_dynamic_pricing'         => 'boolean',
            'dynamic_price_qty_linked'   => 'boolean',
            'is_changeable_price'        => 'boolean',
            'is_installment'             => 'boolean',
            'installment_settings'       => 'array',
            'track_serial'               => 'boolean',
            'parent_product_id'         => 'integer',
            'has_variants'               => 'boolean',
            'variant_attribute_ids'      => 'array',
        ];
    }

    /** The main product of a variant row ("Polo T-Shirt" for "Polo T-Shirt - Red / M"). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_product_id');
    }

    /** Variant rows of a main product. */
    public function variants(): HasMany
    {
        return $this->hasMany(self::class, 'parent_product_id')->orderBy('id');
    }

    /** Attribute values of a variant row (Color = Red, Size = M). */
    public function variantValues(): HasMany
    {
        return $this->hasMany(ProductVariantValue::class)->orderBy('id');
    }

    public function isVariant(): bool
    {
        return $this->parent_product_id !== null;
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductCategory::class,
            'product_product_category',
            'product_id',
            'product_category_id',
        )->withTimestamps()
            ->orderBy('product_categories.parent_id')
            ->orderBy('product_categories.sort_order')
            ->orderBy('product_categories.name');
    }

    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductBrand::class,
            'product_product_brand',
            'product_id',
            'product_brand_id',
        )->withTimestamps()->orderBy('product_brands.name');
    }

    public function originCountry(): BelongsTo
    {
        return $this->belongsTo(ProductCountry::class, 'origin_country_id');
    }

    public function manufactureCountry(): BelongsTo
    {
        return $this->belongsTo(ProductCountry::class, 'manufacture_country_id');
    }

    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    public function imageFile(): BelongsTo
    {
        return $this->belongsTo(FileManagerFile::class, 'file_manager_file_id');
    }

    public function productImages(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function bundleItems(): HasMany
    {
        return $this->hasMany(ProductBundleItem::class, 'bundle_product_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function stockLayers(): HasMany
    {
        return $this->hasMany(ProductStockLayer::class)->orderByDesc('received_at')->orderByDesc('id');
    }

    public function sellingUnits(): HasMany
    {
        return $this->hasMany(ProductSellingUnit::class)->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function imageUrl(): ?string
    {
        return $this->imageFile?->publicUrl();
    }
}
