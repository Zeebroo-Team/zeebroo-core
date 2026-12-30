<?php

use Illuminate\Support\Facades\Route;
use Modules\Hotel\Http\Controllers\Api\BookingApiController;
use Modules\Hotel\Http\Controllers\Api\FrontDeskApiController;
use Modules\Hotel\Http\Controllers\Api\RateApiController;
use Modules\Hotel\Http\Controllers\Api\RoomApiController;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

// EnsureFeatureInPlan: only packages that include Hotel Management can use it.
// Staff also need the hotel_rooms, hotel_bookings or hotel_front_desk permission (checked in the controllers).
Route::middleware(['auth:sanctum', EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class])
    ->prefix('hotel')->name('hotel.')->group(function (): void {
        Route::get('/rooms',           [RoomApiController::class, 'index'])->name('rooms.index');
        Route::post('/rooms',          [RoomApiController::class, 'store'])->name('rooms.store');
        Route::put('/rooms/{room}',    [RoomApiController::class, 'update'])->whereNumber('room')->name('rooms.update');
        Route::delete('/rooms/{room}', [RoomApiController::class, 'destroy'])->whereNumber('room')->name('rooms.destroy');
        Route::patch('/rooms/{room}/status', [RoomApiController::class, 'status'])->whereNumber('room')->name('rooms.status');

        // Reservations and calendar
        Route::get('/calendar',     [BookingApiController::class, 'calendar'])->name('calendar');
        Route::get('/availability', [BookingApiController::class, 'availability'])->name('availability');
        Route::get('/guests',       [BookingApiController::class, 'guests'])->name('guests');
        Route::get('/bookings',           [BookingApiController::class, 'index'])->name('bookings.index');
        Route::post('/bookings',          [BookingApiController::class, 'store'])->name('bookings.store');
        Route::get('/bookings/{booking}', [BookingApiController::class, 'show'])->whereNumber('booking')->name('bookings.show');
        Route::put('/bookings/{booking}', [BookingApiController::class, 'update'])->whereNumber('booking')->name('bookings.update');
        Route::patch('/bookings/{booking}/status', [BookingApiController::class, 'status'])->whereNumber('booking')->name('bookings.status');

        // Front desk
        Route::get('/front-desk',       [FrontDeskApiController::class, 'index'])->name('front-desk');
        Route::get('/front-desk/rooms', [FrontDeskApiController::class, 'rooms'])->name('front-desk.rooms');
        Route::post('/bookings/{booking}/check-in',      [FrontDeskApiController::class, 'checkIn'])->whereNumber('booking')->name('bookings.check-in');
        Route::post('/bookings/{booking}/undo-check-in', [FrontDeskApiController::class, 'undoCheckIn'])->whereNumber('booking')->name('bookings.undo-check-in');
        Route::post('/bookings/{booking}/check-out',     [FrontDeskApiController::class, 'checkOut'])->whereNumber('booking')->name('bookings.check-out');
        Route::get('/bookings/{booking}/departure',      [FrontDeskApiController::class, 'quoteDeparture'])->whereNumber('booking')->name('bookings.departure.quote');
        Route::put('/bookings/{booking}/departure',      [FrontDeskApiController::class, 'changeDeparture'])->whereNumber('booking')->name('bookings.departure');
        Route::post('/stays/{stay}/move',                [FrontDeskApiController::class, 'move'])->whereNumber('stay')->name('stays.move');

        // Room types, seasonal rates and packages
        Route::get('/rates', [RateApiController::class, 'index'])->name('rates.index');
        foreach (['room-types' => 'Type', 'seasons' => 'Season', 'packages' => 'Package'] as $path => $kind) {
            $param = strtolower($kind);
            Route::post("/$path",             [RateApiController::class, "store$kind"])->name("$path.store");
            Route::put("/$path/{{$param}}",    [RateApiController::class, "update$kind"])->whereNumber($param)->name("$path.update");
            Route::delete("/$path/{{$param}}", [RateApiController::class, "destroy$kind"])->whereNumber($param)->name("$path.destroy");
        }
    });
