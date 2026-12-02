<?php

namespace Modules\Product\Support;

/**
 * A manual ProductDiscount set on a main product, copied (never saved) onto one
 * of its variants. Exposes the same properties PosCatalogService / SaleService /
 * PricingCandidates read off a ProductDiscount row, so it merges into the same
 * candidate collection. Read-only on purpose: it can never be persisted by mistake.
 */
final class InheritedDiscountCandidate
{
    public function __construct(
        public readonly int $product_id,
        public readonly ?int $product_selling_unit_id,
        public readonly string $name,
        public readonly string $discount_type,
        public readonly float $discount_value,
        public readonly int $product_discount_id,
        public readonly int $inherited_from_product_id,
    ) {
    }

    /** No-op - keeps this a drop-in alongside Eloquent ProductDiscount rows. */
    public function setRelation(string $relation, mixed $value): static
    {
        return $this;
    }
}
