<?php

use Illuminate\Support\Facades\Route;
use Modules\Hotel\Http\Controllers\GuestPageController;

// The page behind the QR code in a hotel room: /{business}/hotel/{room}/{key}. Only the key finds the room, so nobody
// can guess the page of another room, and a printed card still works when the business or the room gets a new name.
// No session: the phone of the guest keeps one encrypted cookie (see RouteServiceProvider).
Route::get('/room/{token}', [GuestPageController::class, 'old'])->where('token', '[A-Za-z0-9]{32}'); // the first printed cards
Route::prefix('/{slug}/hotel/{name}/{token}')->where(['slug' => '[a-z0-9-]+', 'name' => '[a-z0-9-]+', 'token' => '[a-z0-9]{8}'])->controller(GuestPageController::class)->group(function (): void {
    Route::get('/', 'show')->name('hotel.guest-page');
    Route::get('/state', 'state')->name('hotel.guest-page.state');
    Route::post('/code', 'unlock')->name('hotel.guest-page.code');
    Route::post('/requests', 'ask')->name('hotel.guest-page.requests');
    Route::get('/menu', 'menu')->name('hotel.guest-page.menu');
    Route::post('/food', 'order')->name('hotel.guest-page.food');
    Route::get('/tours', 'tours')->name('hotel.guest-page.tours');
    Route::post('/tours', 'askTour')->name('hotel.guest-page.ask-tour');
    Route::get('/bill', 'bill')->name('hotel.guest-page.bill');
    Route::post('/problems', 'report')->name('hotel.guest-page.problems');
});
