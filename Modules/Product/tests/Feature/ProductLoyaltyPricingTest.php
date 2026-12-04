<?php

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Product\Models\Product;
use Modules\Product\Services\ProductLoyaltyPricingService;

function loyaltyFill(array $input): array
{
    return app(ProductLoyaltyPricingService::class)->fromRequest(Request::create('/', 'POST', $input));
}

test('loyalty prices and a flat offer are saved', function () {
    expect(loyaltyFill([
        'loyalty_redeemable'      => true,
        'loyalty_price'           => '450',
        'loyalty_wholesale_price' => 400,
        'loyalty_offer_type'      => 'flat',
        'loyalty_offer_value'     => 25,
    ]))->toBe([
        'loyalty_price'           => 450.0,
        'loyalty_wholesale_price' => 400.0,
        'loyalty_offer_type'      => 'flat',
        'loyalty_offer_value'     => 25.0,
    ]);
});

test('free, not for sale and no offer drop the offer value', function (?string $type, ?string $expected) {
    $fill = loyaltyFill(['loyalty_redeemable' => true, 'loyalty_offer_type' => $type, 'loyalty_offer_value' => 10]);

    expect($fill['loyalty_offer_type'])->toBe($expected)
        ->and($fill['loyalty_offer_value'])->toBeNull();
})->with([
    ['free', 'free'],
    ['not_for_sale', 'not_for_sale'],
    ['none', null],
    [null, null],
]);

test('free and not for sale drop the loyalty prices', function (string $type) {
    $fill = loyaltyFill(['loyalty_redeemable' => true, 'loyalty_price' => 450, 'loyalty_wholesale_price' => 400, 'loyalty_offer_type' => $type]);

    expect($fill['loyalty_price'])->toBeNull()
        ->and($fill['loyalty_wholesale_price'])->toBeNull();
})->with(['free', 'not_for_sale']);

test('turning loyalty off clears every loyalty field', function () {
    expect(loyaltyFill(['loyalty_redeemable' => false, 'loyalty_price' => 100, 'loyalty_offer_type' => 'free']))
        ->toBe([
            'loyalty_price'           => null,
            'loyalty_wholesale_price' => null,
            'loyalty_offer_type'      => null,
            'loyalty_offer_value'     => null,
        ]);
});

test('a partial update only returns the loyalty keys that were sent', function () {
    expect(loyaltyFill(['loyalty_price' => 99]))->toBe(['loyalty_price' => 99.0]);
});

test('a discount offer needs an amount', function (string $type) {
    loyaltyFill(['loyalty_redeemable' => true, 'loyalty_offer_type' => $type]);
})->with(['flat', 'percentage'])->throws(ValidationException::class);

test('a percentage offer cannot go over 100', function () {
    loyaltyFill(['loyalty_redeemable' => true, 'loyalty_offer_type' => 'percentage', 'loyalty_offer_value' => 150]);
})->throws(ValidationException::class);

test('an unknown offer type is rejected', function () {
    loyaltyFill(['loyalty_offer_type' => 'bogo']);
})->throws(ValidationException::class);

test('loyalty fields are sent to the desktop client as numbers', function () {
    $product = new Product([
        'loyalty_price'           => '450.00',
        'loyalty_wholesale_price' => null,
        'loyalty_offer_type'      => 'percentage',
        'loyalty_offer_value'     => '10',
    ]);

    expect(app(ProductLoyaltyPricingService::class)->toArray($product))->toBe([
        'loyalty_price'           => 450.0,
        'loyalty_wholesale_price' => null,
        'loyalty_offer_type'      => 'percentage',
        'loyalty_offer_value'     => 10.0,
    ]);
});
