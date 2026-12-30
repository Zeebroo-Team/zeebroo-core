<?php

namespace Modules\Hotel\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Hotel';

    public function map(): void
    {
        Route::middleware('api')->prefix('api/v1/pos')->name('api.')->group(module_path($this->name, '/routes/api.php'));
    }
}
