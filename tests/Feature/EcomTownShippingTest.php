<?php

use Modules\Ecommerce\Models\Store;

// Delivery fee by town: the shop's towns pay local_shipping_rate, every other town the island-wide rate.
function townStore(array $attrs = []): Store
{
    return new Store($attrs + ['shop_town' => 'Kandy, Peradeniya', 'local_shipping_rate' => 500, 'shipping_flat_rate' => 800]);
}

it('charges the local fee inside the shop towns, ignoring case and spaces', function () {
    expect(townStore()->shippingFor(1000, 'kandy'))->toBe(500.0)
        ->and(townStore()->shippingFor(1000, '  PERADENIYA '))->toBe(500.0)
        ->and(townStore()->shippingFor(1000, 'Colombo'))->toBe(800.0)
        ->and(townStore()->shippingFor(1000, null))->toBe(800.0);
});

it('can make local delivery free', function () {
    expect(townStore(['local_shipping_rate' => 0])->shippingFor(1000, 'Kandy'))->toBe(0.0)
        ->and(townStore(['local_shipping_rate' => 0])->shippingFor(1000, 'Galle'))->toBe(800.0);
});

it('uses one fee for everyone without a shop town', function () {
    expect(townStore(['shop_town' => null])->shippingFor(1000, 'Kandy'))->toBe(800.0);
});

it('applies the free shipping threshold to both zones', function () {
    $s = townStore(['free_shipping_over' => 5000]);
    expect($s->shippingFor(5000, 'Kandy'))->toBe(0.0)
        ->and($s->shippingFor(5000, 'Galle'))->toBe(0.0)
        ->and($s->shippingFor(4999, 'Galle'))->toBe(800.0);
});
