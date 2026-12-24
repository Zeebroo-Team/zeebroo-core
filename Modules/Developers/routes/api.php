<?php

use Illuminate\Support\Facades\Route;
use Modules\Developers\Http\Controllers\Api\DeveloperApiKeyApiController;
use Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController;

Route::middleware(['auth:sanctum'])->prefix('v1/developers')->name('developers.')->group(function (): void {
    // API Keys
    Route::get   ('keys',                    [DeveloperApiKeyApiController::class, 'index'])->name('keys.index');
    Route::post  ('keys',                    [DeveloperApiKeyApiController::class, 'store'])->name('keys.store');
    Route::patch ('keys/{id}/toggle',        [DeveloperApiKeyApiController::class, 'toggle'])->where('id', '[0-9]+')->name('keys.toggle');
    Route::delete('keys/{id}',              [DeveloperApiKeyApiController::class, 'destroy'])->where('id', '[0-9]+')->name('keys.destroy');

    // Webhooks
    Route::get   ('webhooks',                        [DeveloperWebhookApiController::class, 'index'])->name('webhooks.index');
    Route::post  ('webhooks',                        [DeveloperWebhookApiController::class, 'store'])->name('webhooks.store');
    Route::get   ('webhooks/events/{event}/sample',  [DeveloperWebhookApiController::class, 'eventSample'])->where('event', '[a-z0-9_.]+')->name('webhooks.events.sample');
    Route::patch ('webhooks/{id}',                   [DeveloperWebhookApiController::class, 'update'])->where('id', '[0-9]+')->name('webhooks.update');
    Route::post  ('webhooks/{id}/regenerate-secret', [DeveloperWebhookApiController::class, 'regenerateSecret'])->where('id', '[0-9]+')->name('webhooks.regenerate-secret');
    Route::post  ('webhooks/{id}/test',              [DeveloperWebhookApiController::class, 'test'])->where('id', '[0-9]+')->name('webhooks.test');
    Route::get   ('webhooks/{id}/deliveries',                    [DeveloperWebhookApiController::class, 'deliveries'])->where('id', '[0-9]+')->name('webhooks.deliveries');
    Route::get   ('webhooks/{id}/deliveries/{delivery}',         [DeveloperWebhookApiController::class, 'delivery'])->where(['id' => '[0-9]+', 'delivery' => '[0-9]+'])->name('webhooks.deliveries.show');
    Route::post  ('webhooks/{id}/deliveries/{delivery}/redeliver',[DeveloperWebhookApiController::class, 'redeliver'])->where(['id' => '[0-9]+', 'delivery' => '[0-9]+'])->name('webhooks.deliveries.redeliver');
    Route::delete('webhooks/{id}',                   [DeveloperWebhookApiController::class, 'destroy'])->where('id', '[0-9]+')->name('webhooks.destroy');
});
