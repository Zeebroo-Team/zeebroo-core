<?php

namespace Modules\Developers\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Developers\Console\PruneWebhookDeliveriesCommand;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DevelopersServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Developers';
    protected string $nameLower = 'developers';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    protected array $commands = [
        PruneWebhookDeliveriesCommand::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // stock.low / stock.out webhooks when a product's stock drops past the limit
        \Modules\Product\Models\Product::observe(\Modules\Developers\Observers\ProductStockObserver::class);

        $this->app->booted(function () {
            $this->app->make(Schedule::class)
                ->command('developers:prune-webhook-deliveries')
                ->dailyAt('03:30');
        });
    }
}
