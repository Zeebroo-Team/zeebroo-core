<?php

use Illuminate\Support\Facades\Route;
use Modules\Hotel\Http\Controllers\Api\RateApiController;
use Modules\Hotel\Http\Controllers\Api\RoomApiController;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

// EnsureFeatureInPlan: only packages that include Hotel Management can use it.
// Staff also need the hotel_rooms permission (checked in the controller).
Route::middleware(['auth:sanctum', EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class])
    ->prefix('hotel')->name('hotel.')->group(function (): void {
        Route::get('/rooms',           [RoomApiController::class, 'index'])->name('rooms.index');
        Route::post('/rooms',          [RoomApiController::class, 'store'])->name('rooms.store');
        Route::put('/rooms/{room}',    [RoomApiController::class, 'update'])->whereNumber('room')->name('rooms.update');
        Route::delete('/rooms/{room}', [RoomApiController::class, 'destroy'])->whereNumber('room')->name('rooms.destroy');
        Route::patch('/rooms/{room}/status', [RoomApiController::class, 'status'])->whereNumber('room')->name('rooms.status');

        // Room types, seasonal rates and packages
        Route::get('/rates', [RateApiController::class, 'index'])->name('rates.index');
        foreach (['room-types' => 'Type', 'seasons' => 'Season', 'packages' => 'Package'] as $path => $kind) {
            $param = strtolower($kind);
            Route::post("/$path",             [RateApiController::class, "store$kind"])->name("$path.store");
            Route::put("/$path/{{$param}}",    [RateApiController::class, "update$kind"])->whereNumber($param)->name("$path.update");
            Route::delete("/$path/{{$param}}", [RateApiController::class, "destroy$kind"])->whereNumber($param)->name("$path.destroy");
        }
    });
