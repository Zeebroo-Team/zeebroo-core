<?php

use Illuminate\Support\Facades\Route;
use Modules\Pos\Http\Middleware\PosIdempotency;
use Modules\Ecommerce\Http\Controllers\Api\EcommerceApiController;
use Modules\Ecommerce\Http\Controllers\Api\CustomTemplateApiController;
use Modules\Ecommerce\Http\Controllers\Api\ShopApiController;
use Modules\Ecommerce\Http\Controllers\StorefrontController;

// Desktop (Electron) E-Commerce tab — manage the business's online store.
// PosIdempotency: writes the desktop app queued offline (Idempotency-Key header) run once.
// EnsureSubscriptionSettled: locked (overdue / trial expired) businesses can't use it.
// EnsureFeatureInPlan: only packages that include E-Commerce can use it.
Route::middleware([
    'auth:sanctum',
    \Modules\Pos\Http\Middleware\EnsureSubscriptionSettled::class,
    \Modules\Pos\Http\Middleware\EnsureFeatureInPlan::class,
    PosIdempotency::class,
])->prefix('v1/pos')->name('pos.')->group(function () {

    $c = EcommerceApiController::class;

    // Dashboard
    Route::get   ('ecom/dashboard',              [$c, 'dashboard'])        ->name('ecom.dashboard');

    // Website / store settings
    Route::get   ('ecom/store',                  [$c, 'storeShow'])        ->name('ecom.store.show');
    Route::patch ('ecom/store',                  [$c, 'storeUpdate'])      ->name('ecom.store.update');
    // Website Design live preview: renders an unsaved design, saves nothing
    Route::post  ('ecom/store/preview',          [$c, 'storePreview'])     ->name('ecom.store.preview');
    // "Write with AI": drafts store copy (About us, FAQ answers...), saves nothing
    Route::post  ('ecom/ai/write',               [$c, 'aiWrite'])          ->middleware('throttle:20,1')->name('ecom.ai.write');

    // Online products (catalog products published to the website)
    Route::get   ('ecom/listings',               [$c, 'listingIndex'])     ->name('ecom.listings.index');
    Route::get   ('ecom/listings/candidates',    [$c, 'listingCandidates'])->name('ecom.listings.candidates');
    Route::get   ('ecom/listings/categories',    [$c, 'listingCategories'])->name('ecom.listings.categories');
    Route::post  ('ecom/listings',               [$c, 'listingStore'])     ->name('ecom.listings.store');
    Route::post  ('ecom/listings/bulk',          [$c, 'listingBulk'])      ->name('ecom.listings.bulk');
    Route::patch ('ecom/listings/{id}',         [$c, 'listingUpdate'])    ->where('id', '[0-9]+')->name('ecom.listings.update');
    Route::delete('ecom/listings/{id}',          [$c, 'listingDestroy'])   ->where('id', '[0-9]+')->name('ecom.listings.destroy');

    // Web orders
    Route::get   ('ecom/orders',                 [$c, 'orderIndex'])       ->name('ecom.orders.index');
    Route::get   ('ecom/orders/{id}',            [$c, 'orderShow'])        ->where('id', '[0-9]+')->name('ecom.orders.show');
    Route::patch ('ecom/orders/{id}',            [$c, 'orderUpdate'])      ->where('id', '[0-9]+')->name('ecom.orders.update');

    // Contact messages sent from the website's contact form (inbox + unread badge)
    Route::get   ('ecom/messages',               [$c, 'messageIndex'])     ->name('ecom.messages.index');
    Route::get   ('ecom/messages/summary',       [$c, 'messageSummary'])   ->name('ecom.messages.summary');
    Route::post  ('ecom/messages/read-all',      [$c, 'messageReadAll'])   ->name('ecom.messages.read-all');
    Route::get   ('ecom/messages/{id}',          [$c, 'messageShow'])      ->where('id', '[0-9]+')->name('ecom.messages.show');
    Route::patch ('ecom/messages/{id}',          [$c, 'messageUpdate'])    ->where('id', '[0-9]+')->name('ecom.messages.update');
    Route::delete('ecom/messages/{id}',          [$c, 'messageDestroy'])   ->where('id', '[0-9]+')->name('ecom.messages.destroy');

    // Payment gateways (Stripe, PayPal, PayHere, bank IPGs) — secrets are write-only
    Route::get   ('ecom/payment-gateways',           [$c, 'gatewayIndex'])  ->name('ecom.gateways.index');
    Route::patch ('ecom/payment-gateways/{gateway}', [$c, 'gatewayUpdate']) ->where('gateway', '[a-z_]+')->name('ecom.gateways.update');

    // Website templates (selection is saved via PATCH ecom/store { template })
    Route::get   ('ecom/templates',              [$c, 'templateIndex'])    ->name('ecom.templates.index');

    // Custom template (a developer's HTML site on the public Shop API) and website export
    $ct = CustomTemplateApiController::class;
    Route::get   ('ecom/custom-template',          [$ct, 'show'])          ->name('ecom.custom-template.show');
    Route::get   ('ecom/custom-template/starter',  [$ct, 'starter'])       ->name('ecom.custom-template.starter');
    Route::get   ('ecom/custom-template/package',  [$ct, 'package'])       ->name('ecom.custom-template.package');
    Route::post  ('ecom/custom-template',          [$ct, 'upload'])        ->middleware('throttle:20,1')->name('ecom.custom-template.upload');
    Route::patch ('ecom/custom-template',          [$ct, 'update'])        ->name('ecom.custom-template.update');
    Route::delete('ecom/custom-template',          [$ct, 'destroy'])       ->name('ecom.custom-template.destroy');
    Route::get   ('ecom/website/export',           [$ct, 'export'])        ->name('ecom.website.export');

    // Homepage slider
    Route::get   ('ecom/slides',                 [$c, 'slideIndex'])       ->name('ecom.slides.index');
    Route::post  ('ecom/slides',                 [$c, 'slideStore'])       ->name('ecom.slides.store');
    Route::post  ('ecom/slides/reorder',         [$c, 'slideReorder'])     ->name('ecom.slides.reorder');
    Route::patch ('ecom/slides/{id}',            [$c, 'slideUpdate'])      ->where('id', '[0-9]+')->name('ecom.slides.update');
    Route::delete('ecom/slides/{id}',            [$c, 'slideDestroy'])     ->where('id', '[0-9]+')->name('ecom.slides.destroy');
});

// Public Shop API: custom website templates and websites exported to another server read the
// store and its products here, and send orders / tracking / contact messages (CORS open on api/*,
// no CSRF). Documented for developers in resources/starter-template/API.md.
Route::prefix('v1/shop/{slug}')->where(['slug' => '[a-z0-9-]+'])->name('ecommerce.shop-api.')->group(function () {
    Route::get ('',          [ShopApiController::class, 'store'])   ->middleware('throttle:120,1')->name('store');
    Route::get ('catalog',   [ShopApiController::class, 'catalog']) ->middleware('throttle:120,1')->name('catalog');
    Route::post('checkout',  [StorefrontController::class, 'checkout'])->middleware('throttle:10,1')->name('checkout');
    Route::post('track',     [StorefrontController::class, 'track'])   ->middleware('throttle:10,1')->name('track');
    Route::post('contact',   [StorefrontController::class, 'contact']) ->middleware('throttle:5,1') ->name('contact');
    // Hosted template pages save their window.name here (sandboxed pages have no localStorage).
    Route::post('visitor-storage', [ShopApiController::class, 'saveVisitorStorage'])->middleware('throttle:120,1')->name('visitor-storage');
});

// Public, unauthenticated gateway callbacks (no CSRF on the api group).
Route::post('shop/{slug}/payhere/notify', [StorefrontController::class, 'payhereNotify'])
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('ecommerce.payhere.notify');
// OnePay callback URL (merchant pastes it into their OnePay app). Unsigned: only triggers a status check.
Route::post('shop/{slug}/onepay/notify', [StorefrontController::class, 'onepayNotify'])
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('ecommerce.onepay.notify');
// WEBXPAY return URL (merchant adds it in the WEBXPAY dashboard). The customer's browser POSTs the signed result here.
Route::post('shop/{slug}/webxpay/return', [StorefrontController::class, 'webxpayReturn'])
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('ecommerce.webxpay.return');
// DirectPay _responseUrl: signed result posted by DirectPay's servers (sent with every payment request).
Route::post('shop/{slug}/directpay/notify', [StorefrontController::class, 'directpayNotify'])
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('ecommerce.directpay.notify');
// Genie Business webhook (sent with each transaction). Only a pointer: the transaction is re-fetched from Genie.
Route::post('shop/{slug}/genie/notify', [StorefrontController::class, 'genieNotify'])
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('ecommerce.genie.notify');
// Payments.lk webhook URL (merchant adds it in the Payments.lk dashboard). Only a pointer: the checkout is re-fetched.
Route::post('shop/{slug}/paymentslk/notify', [StorefrontController::class, 'paymentsLkNotify'])
    ->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('ecommerce.paymentslk.notify');
// Cybersource Secure Acceptance (HNB, Sampath, Commercial Bank): browser receipt + back-office post.
Route::post('shop/{slug}/cybersource/{gateway}/return', [StorefrontController::class, 'cybersourceReturn'])
    ->where(['slug' => '[a-z0-9-]+', 'gateway' => '[a-z_]+'])->middleware('throttle:60,1')->name('ecommerce.cybersource.return');
