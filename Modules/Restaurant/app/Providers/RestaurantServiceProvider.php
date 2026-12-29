<?php

namespace Modules\Restaurant\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Restaurant\Console\Commands\ExpireOutsourcedStockCommand;
use Nwidart\Modules\Support\ModuleServiceProvider;

class RestaurantServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Restaurant';
    protected string $nameLower = 'restaurant';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    protected array $commands = [
        ExpireOutsourcedStockCommand::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->app->booted(function () {
            $this->app->make(Schedule::class)->command('restaurant:expire-outsourced')->hourly();
        });
    }
}
