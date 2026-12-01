<?php

namespace Modules\Product\Services;

use Illuminate\Support\Collection;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;
use Modules\Product\Support\CampaignDiscountCandidate;
use Modules\Product\Support\InheritedDiscountCandidate;

/**
 * Every active discount candidate (manual discounts + sale campaigns) for a set
 * of products - the one place the POS card, the variant picker, the offline
 * sync fingerprints and the checkout price all read discounts from, so they
 * always agree.
 *
 * Product variants: a discount / campaign item on a main product also applies
 * to each of its variants. Those candidates are copied onto the variant id
 * (base price only - selling units belong to the main product row), placed
 * AFTER the variant's own candidates, and the existing best-price rule
 * (PricingCandidates::pickBest, which keeps the first on a tie) chooses.
 * Products without a parent get exactly the same candidates as before.
 */
class ProductPricingCandidatesService
{
    public function __construct(
        private readonly ProductDiscountService $discounts,
        private readonly SaleCampaignService $campaigns,
    ) {
    }

    /**
     * @param  list<int|string>  $productIds
     * @return Collection<int, mixed>
     */
    public function activeForProducts(Business $business, array $productIds): Collection
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return collect();
        }

        // variant id => main product id (only for the ids that are variants)
        $parentOf = [];
        foreach (array_chunk($productIds, 1000) as $chunk) {
            Product::query()
                ->where('business_id', $business->id)
                ->whereIn('id', $chunk)
                ->whereNotNull('parent_product_id')
                ->get(['id', 'parent_product_id'])
                ->each(function (Product $p) use (&$parentOf) {
                    $parentOf[(int) $p->id] = (int) $p->parent_product_id;
                });
        }

        $own = $this->load($business, $productIds);
        if ($parentOf === []) {
            return $own; // no variants involved - identical to the old behaviour
        }

        $parentIds = array_values(array_unique($parentOf));
        // Parent candidates already loaded (a main product listed next to its variants) are reused.
        $missingParents = array_values(array_diff($parentIds, $productIds));
        $parentCandidates = $own->filter(fn ($c) => in_array((int) $c->product_id, $parentIds, true))
            ->concat($this->load($business, $missingParents))
            ->filter(fn ($c) => $c->product_selling_unit_id === null)
            ->groupBy(fn ($c) => (int) $c->product_id);

        if ($parentCandidates->isEmpty()) {
            return $own;
        }

        $inherited = collect();
        foreach ($parentOf as $variantId => $parentId) {
            foreach ($parentCandidates->get($parentId, collect()) as $candidate) {
                $inherited->push($this->copyFor($candidate, $variantId, $parentId));
            }
        }

        // Own candidates first: on an equal price the variant's own discount is kept.
        return $own->concat($inherited)->values();
    }

    /**
     * @param  list<int>  $ids
     */
    private function load(Business $business, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return $this->discounts->activeForProducts($business, $ids)
            ->concat($this->campaigns->activeForProducts($business, $ids));
    }

    private function copyFor(mixed $candidate, int $variantId, int $parentId): mixed
    {
        if ($candidate instanceof CampaignDiscountCandidate) {
            return new CampaignDiscountCandidate(
                product_id: $variantId,
                product_selling_unit_id: null,
                name: $candidate->name,
                discount_type: $candidate->discount_type,
                discount_value: (float) $candidate->discount_value,
                campaign_id: $candidate->campaign_id,
            );
        }

        return new InheritedDiscountCandidate(
            product_id: $variantId,
            product_selling_unit_id: null,
            name: (string) $candidate->name,
            discount_type: (string) $candidate->discount_type,
            discount_value: (float) $candidate->discount_value,
            product_discount_id: (int) $candidate->id,
            inherited_from_product_id: $parentId,
        );
    }
}
