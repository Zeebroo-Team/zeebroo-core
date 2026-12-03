<?php

use Illuminate\Support\Facades\Route;
use Modules\Pos\Http\Middleware\PosIdempotency;
use Modules\Service\Http\Controllers\Api\JobOrderApiController;
use Modules\Service\Http\Controllers\Api\ServicePosController;

// PosIdempotency: writes the desktop app queued offline (Idempotency-Key header) run once.
Route::middleware(['auth:sanctum', PosIdempotency::class])->prefix('v1/pos')->name('service.pos.')->group(function (): void {
    Route::get ('service/pos/catalog',  [ServicePosController::class, 'catalog'])->name('catalog');
    Route::post('service/pos/checkout', [ServicePosController::class, 'checkout'])->name('checkout');

    // Repair / job orders (Services → Jobs, POS → Jobs). Handed over through POST online/checkout (item_type=job).
    Route::get   ('jobs/statuses',                [JobOrderApiController::class, 'statuses'])       ->name('jobs.statuses.index');
    Route::post  ('jobs/statuses',                [JobOrderApiController::class, 'storeStatus'])    ->name('jobs.statuses.store');
    Route::post  ('jobs/statuses/reorder',        [JobOrderApiController::class, 'reorderStatuses'])->name('jobs.statuses.reorder');
    Route::put   ('jobs/statuses/{status}',       [JobOrderApiController::class, 'updateStatus'])   ->whereNumber('status')->name('jobs.statuses.update');
    Route::delete('jobs/statuses/{status}',       [JobOrderApiController::class, 'destroyStatus'])  ->whereNumber('status')->name('jobs.statuses.destroy');

    Route::get   ('jobs/templates',               [JobOrderApiController::class, 'templates'])      ->name('jobs.templates.index');
    Route::post  ('jobs/templates',               [JobOrderApiController::class, 'storeTemplate'])  ->name('jobs.templates.store');
    Route::put   ('jobs/templates/{template}',    [JobOrderApiController::class, 'updateTemplate']) ->whereNumber('template')->name('jobs.templates.update');
    Route::delete('jobs/templates/{template}',    [JobOrderApiController::class, 'destroyTemplate'])->whereNumber('template')->name('jobs.templates.destroy');

    Route::get   ('jobs/orders',                  [JobOrderApiController::class, 'index'])          ->name('jobs.orders.index');
    Route::post  ('jobs/orders',                  [JobOrderApiController::class, 'store'])          ->name('jobs.orders.store');
    Route::get   ('jobs/orders/{job}',            [JobOrderApiController::class, 'show'])           ->whereNumber('job')->name('jobs.orders.show');
    Route::put   ('jobs/orders/{job}',            [JobOrderApiController::class, 'update'])         ->whereNumber('job')->name('jobs.orders.update');
    Route::post  ('jobs/orders/{job}/status',     [JobOrderApiController::class, 'changeStatus'])   ->whereNumber('job')->name('jobs.orders.status');
    Route::post  ('jobs/orders/{job}/payments',   [JobOrderApiController::class, 'addPayment'])     ->whereNumber('job')->name('jobs.orders.payments');
});
