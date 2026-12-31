<?php

namespace Modules\Hotel\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;

class HotelServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Hotel';
    protected string $nameLower = 'hotel';

    protected array $providers = [
        RouteServiceProvider::class,
    ];
}
