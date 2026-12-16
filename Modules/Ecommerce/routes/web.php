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
// Custom template files are requested by a sandboxed page (opaque origin), so to the browser every
// request is cross-site: it rejects the Lax session and XSRF cookies and logs an error per file.
// These routes need no session, so they skip it (the zb_visit cookie still works: cookie
// encryption and queued cookies stay on).
Route::withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
])->group(function () {
    // Files of the store's uploaded custom template (Website Design > Custom template). Served sandboxed.
    Route::get ('shop/{slug}/site/{path}', [StorefrontController::class, 'siteFile'])
        ->where(['slug' => '[a-z0-9-]+', 'path' => '[A-Za-z0-9._\-/ %()]+'])->name('ecommerce.storefront.site');
    // The same files for the desktop's live preview (also before the template is switched on): orders and
    // messages are not sent from it. No path = the start page.
    Route::get ('shop/{slug}/preview/{path?}', [StorefrontController::class, 'previewFile'])
        ->where(['slug' => '[a-z0-9-]+', 'path' => '[A-Za-z0-9._\-/ %()]+'])->name('ecommerce.storefront.preview');
    // Website extras added to a custom template (chat box, WhatsApp button), as one script.
    Route::get ('shop/{slug}/extras.js', [StorefrontController::class, 'extras'])
        ->where('slug', '[a-z0-9-]+')->name('ecommerce.storefront.extras');
});
// Opens the bank's Mastercard Gateway (MPGS) hosted payment page for an order.
Route::get ('shop/{slug}/pay/{token}', [StorefrontController::class, 'pay'])
    ->where(['slug' => '[a-z0-9-]+', 'token' => '[A-Za-z0-9]{48}'])->name('ecommerce.storefront.pay');
