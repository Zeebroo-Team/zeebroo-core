<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Modules\Product\Models\Product;

class Listing extends Model
{
    protected $table = 'ecom_listings';

    protected $fillable = [
        'business_id',
        'product_id',
        'is_published',
        'is_featured',
        'online_price',
        'compare_at_price',
        'title',
        'description',
        'variant_ids',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'variant_ids'      => 'array',
            'is_published'     => 'boolean',
            'is_featured'      => 'boolean',
            'online_price'     => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'sort_order'       => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function displayTitle(): string
    {
        return (string) ($this->title ?: $this->product?->name ?: 'Product');
    }

    public function displayDescription(): ?string
    {
        return $this->description ?: $this->product?->description;
    }

    /** Effective selling price on the website. */
    public function price(): float
    {
        return $this->online_price !== null
            ? (float) $this->online_price
            : (float) ($this->product?->unit_price ?? 0);
    }

    /** Price of one variant of this listing: the web price when set, else the variant's own price. */
    public function variantPrice(Product $variant): float
    {
        return $this->online_price !== null
            ? (float) $this->online_price
            : (float) ($variant->unit_price ?? 0);
    }

    /**
     * Variants of a main product sold on the website: active ones, limited to variant_ids
     * when the store owner picked some (null = all, including variants added later).
     * Needs product.variants loaded (or loads it).
     */
    public function sellableVariants(): Collection
    {
        $p = $this->product;
        if (! $p || ! $p->has_variants) {
            return collect();
        }
        $ids = is_array($this->variant_ids) ? array_map('intval', $this->variant_ids) : null;

        return $p->variants
            ->filter(fn (Product $v) => $v->is_active && ($ids === null || in_array((int) $v->id, $ids, true)))
            ->values();
    }
}
