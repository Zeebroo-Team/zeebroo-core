<?php

use Illuminate\Support\Facades\Route;
use Modules\Ecommerce\Http\Controllers\StorefrontController;

// Public online store managed from the desktop E-Commerce tab.
Route::get ('shop/{slug}',          [StorefrontController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')->name('ecommerce.storefront');
Route::post('shop/{slug}/checkout', [StorefrontController::class, 'checkout'])
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:10,1')->name('ecommerce.storefront.checkout');
// Order tracking (order number + phone used at checkout).
Route::post('shop/{slug}/track',    [StorefrontController::class, 'track'])
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:10,1')->name('ecommerce.storefront.track');
// Contact form on the Contact us page (Website Design → Contact page). Saved to the desktop Messages inbox.
Route::post('shop/{slug}/contact',  [StorefrontController::class, 'contact'])
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:5,1')->name('ecommerce.storefront.contact');
// Order confirmation / payment return page (every redirect gateway returns here). The token is a private 48-char secret.
Route::get ('shop/{slug}/order/{token}', [StorefrontController::class, 'order'])
    ->where(['slug' => '[a-z0-9-]+', 'token' => '[A-Za-z0-9]{48}'])->name('ecommerce.storefront.order');
// Opens the bank's Mastercard Gateway (MPGS) hosted payment page for an order.
Route::get ('shop/{slug}/pay/{token}', [StorefrontController::class, 'pay'])
    ->where(['slug' => '[a-z0-9-]+', 'token' => '[A-Za-z0-9]{48}'])->name('ecommerce.storefront.pay');
