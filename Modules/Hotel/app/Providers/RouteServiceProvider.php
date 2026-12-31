<?php

namespace Modules\Hotel\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Hotel';

    public function boot(): void
    {
        // Counted per room: all guests of a hotel share one internet address
        RateLimiter::for('hotel-guest-page', fn (Request $request) => Limit::perMinute($request->isMethod('GET') ? 120 : 15)
            ->by($request->method().'|'.$request->route('token').'|'.$request->ip()));
        parent::boot();
    }

    public function map(): void
    {
        Route::middleware('api')->prefix('api/v1/pos')->name('api.')->group(module_path($this->name, '/routes/api.php'));
        Route::middleware([EncryptCookies::class, 'throttle:hotel-guest-page'])->group(module_path($this->name, '/routes/guest.php'));
    }
}
