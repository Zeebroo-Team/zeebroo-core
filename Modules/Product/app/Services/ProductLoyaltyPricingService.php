<?php

namespace Modules\Product\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Product\Models\Product;

/**
 * Loyalty customer pricing on loyalty-redeemable products.
 *
 * A customer selected in the POS cart pays loyalty_price (or
 * loyalty_wholesale_price when they are a wholesale customer) instead of the
 * normal price, and the offer type is applied on top of that.
 */
class ProductLoyaltyPricingService
{
    public const OFFER_FLAT = 'flat';

    public const OFFER_PERCENTAGE = 'percentage';

    public const OFFER_FREE = 'free';

    public const OFFER_NOT_FOR_SALE = 'not_for_sale';

    public const OFFER_TYPES = [self::OFFER_FLAT, self::OFFER_PERCENTAGE, self::OFFER_FREE, self::OFFER_NOT_FOR_SALE];

    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'loyalty_price'           => 'nullable|numeric|min:0',
            'loyalty_wholesale_price' => 'nullable|numeric|min:0',
            'loyalty_offer_type'      => 'nullable|string|in:none,' . implode(',', self::OFFER_TYPES),
            'loyalty_offer_value'     => 'nullable|numeric|min:0',
        ];
    }

    /**
     * Validated, normalized loyalty columns from the request. Only keys the
     * request sent are returned, so a partial update leaves the rest alone.
     * Turning loyalty off clears every loyalty price and offer.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function fromRequest(Request $request): array
    {
        $request->validate($this->rules());

        if ($request->has('loyalty_redeemable') && ! $request->boolean('loyalty_redeemable')) {
            return [
                'loyalty_price'           => null,
                'loyalty_wholesale_price' => null,
                'loyalty_offer_type'      => null,
                'loyalty_offer_value'     => null,
            ];
        }

        $out = [];
        foreach (['loyalty_price', 'loyalty_wholesale_price'] as $key) {
            if ($request->has($key)) {
                $value = $request->input($key);
                $out[$key] = $value === null || $value === '' ? null : round((float) $value, 4);
            }
        }

        if ($request->has('loyalty_offer_type')) {
            $type = $request->input('loyalty_offer_type');
            $type = in_array($type, self::OFFER_TYPES, true) ? $type : null;
            $out['loyalty_offer_type'] = $type;

            $value = $request->input('loyalty_offer_value');
            $value = $value === null || $value === '' ? null : (float) $value;

            if (in_array($type, [self::OFFER_FLAT, self::OFFER_PERCENTAGE], true)) {
                if ($value === null || $value <= 0) {
                    throw ValidationException::withMessages([
                        'loyalty_offer_value' => [$type === self::OFFER_FLAT
                            ? 'Enter the discount amount for loyalty customers.'
                            : 'Enter the discount percentage for loyalty customers.'],
                    ]);
                }
                if ($type === self::OFFER_PERCENTAGE && $value > 100) {
                    throw ValidationException::withMessages([
                        'loyalty_offer_value' => ['The loyalty discount percentage cannot be more than 100.'],
                    ]);
                }
                $out['loyalty_offer_value'] = round($value, 4);
            } else {
                $out['loyalty_offer_value'] = null;
            }

            // Free / Not for sale charge loyalty customers no price, so none is kept.
            if (in_array($type, [self::OFFER_FREE, self::OFFER_NOT_FOR_SALE], true)) {
                $out['loyalty_price'] = null;
                $out['loyalty_wholesale_price'] = null;
            }
        }

        return $out;
    }

    /**
     * Unit price a selected customer pays for a loyalty product at checkout,
     * or null when loyalty pricing does not apply (product not redeemable).
     * Mirrors the desktop cart (_loyaltyCartPrice): loyalty price (or loyalty
     * wholesale price for a wholesale customer), falling back to the normal
     * price, with the offer applied on top.
     *
     * @param  float  $normalPrice  What the line would sell at otherwise (after catalog discounts).
     *
     * @throws ValidationException when the product is not for sale to loyalty customers
     */
    public function unitPriceFor(Product $product, ?string $customerType, float $normalPrice): ?float
    {
        if (! $product->loyalty_redeemable) {
            return null;
        }

        $offer = $product->loyalty_offer_type;
        if ($offer === self::OFFER_NOT_FOR_SALE) {
            throw ValidationException::withMessages([
                'items' => ["\"{$product->name}\" is not for sale to loyalty customers."],
            ]);
        }
        if ($offer === self::OFFER_FREE) {
            return 0.0;
        }

        $base = $customerType === 'wholesale'
            ? ($product->loyalty_wholesale_price ?? $product->wholesale_price ?? $normalPrice)
            : ($product->loyalty_price ?? $normalPrice);
        $base = (float) $base;

        $value = (float) ($product->loyalty_offer_value ?? 0);
        if ($offer === self::OFFER_FLAT) {
            $base = max(0.0, $base - $value);
        } elseif ($offer === self::OFFER_PERCENTAGE) {
            $base = $base * (1 - min(100.0, $value) / 100);
        }

        return round($base, 2);
    }

    /**
     * Loyalty fields in the shape the desktop client reads.
     *
     * @return array<string, mixed>
     */
    public function toArray(Product $product): array
    {
        return [
            'loyalty_price'           => $product->loyalty_price !== null ? (float) $product->loyalty_price : null,
            'loyalty_wholesale_price' => $product->loyalty_wholesale_price !== null ? (float) $product->loyalty_wholesale_price : null,
            'loyalty_offer_type'      => $product->loyalty_offer_type,
            'loyalty_offer_value'     => $product->loyalty_offer_value !== null ? (float) $product->loyalty_offer_value : null,
        ];
    }
}
