<?php

use Illuminate\Support\Facades\Route;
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
    });
