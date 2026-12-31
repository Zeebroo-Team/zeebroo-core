<?php

use Illuminate\Support\Facades\Route;
use Modules\Hotel\Http\Controllers\GuestPageController;

// The page behind the QR code in a hotel room. The address holds 32 random letters, never a room number.
// No session: the phone of the guest keeps one encrypted cookie (see RouteServiceProvider).
Route::prefix('/room/{token}')->where(['token' => '[A-Za-z0-9]{32}'])->controller(GuestPageController::class)->group(function (): void {
    Route::get('/', 'show')->name('hotel.guest-page');
    Route::get('/state', 'state')->name('hotel.guest-page.state');
    Route::post('/code', 'unlock')->name('hotel.guest-page.code');
    Route::post('/requests', 'ask')->name('hotel.guest-page.requests');
    Route::post('/problems', 'report')->name('hotel.guest-page.problems');
});
