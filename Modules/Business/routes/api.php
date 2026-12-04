<?php

use Illuminate\Support\Facades\Route;
use Modules\Business\Http\Controllers\Api\BusinessPublicPageApiController;
use Modules\Business\Http\Controllers\BusinessController;

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::apiResource('businesses', BusinessController::class)->names('business');
});

// Desktop (Electron) account menu → Business Profile: the business's public single page.
// PosIdempotency: writes the desktop app queued offline (Idempotency-Key header) run once.
Route::middleware([
    'auth:sanctum',
    \Modules\Pos\Http\Middleware\EnsureSubscriptionSettled::class,
    \Modules\Pos\Http\Middleware\PosIdempotency::class,
])->prefix('v1/pos')->name('pos.')->group(function () {
    $c = BusinessPublicPageApiController::class;

    Route::get  ('business-profile',          [$c, 'show'])    ->name('business-profile.show');
    Route::patch('business-profile',          [$c, 'update'])  ->name('business-profile.update');
    Route::get  ('business-profile/products', [$c, 'products'])->name('business-profile.products');
    Route::get  ('business-profile/template-previews', [$c, 'templatePreviews'])->name('business-profile.template-previews');
    Route::get  ('business-profile/part-previews',     [$c, 'partPreviews'])    ->name('business-profile.part-previews');
    // Complaints customers sent from the public page, worked through in the desktop window
    Route::get  ('business-profile/customers',              [$c, 'accountCustomers'])->name('business-profile.customers');
    Route::get  ('business-profile/complaints',             [$c, 'complaints'])     ->name('business-profile.complaints');
    Route::patch('business-profile/complaints/{complaint}', [$c, 'updateComplaint'])->whereNumber('complaint')->name('business-profile.complaints.update');
    Route::get  ('business-profile/complaints/{complaint}/customer', [$c, 'complaintCustomer'])->whereNumber('complaint')->name('business-profile.complaints.customer');
    Route::get  ('business-profile/complaints/{complaint}/messages', [$c, 'complaintMessages'])->whereNumber('complaint')->name('business-profile.complaints.messages');
    Route::post ('business-profile/complaints/{complaint}/messages', [$c, 'sendComplaintMessage'])->whereNumber('complaint')->middleware('throttle:60,1')->name('business-profile.complaints.messages.send');
});
