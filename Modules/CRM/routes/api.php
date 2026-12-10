<?php

use Illuminate\Support\Facades\Route;
use Modules\CRM\Http\Controllers\Api\CrmExternalLeadApiController;
use Modules\CRM\Http\Controllers\Api\CrmWebsiteFormApiController;
use Modules\CRM\Http\Middleware\AuthenticateCrmApiKey;
use Modules\CRM\Http\Middleware\ForceJsonResponse;

// Loaded with the "api" middleware, the /api prefix and the "api." name prefix (RouteServiceProvider).

// A business's own website posting its own HTML form into a published CRM form - no key,
// the form token is the address. Open to any origin (CORS on api/*), rate-limited per visitor.
Route::middleware([ForceJsonResponse::class, 'throttle:20,1'])
    ->prefix('v1/public/crm')->name('crm.public.')->group(function (): void {
        Route::get ('forms/{token}',        [CrmWebsiteFormApiController::class, 'show'])  ->where('token', '[A-Za-z0-9_-]+')->name('forms.show');
        Route::post('forms/{token}/submit', [CrmWebsiteFormApiController::class, 'submit'])->where('token', '[A-Za-z0-9_-]+')->name('forms.submit');
    });

// Other systems (website backend, booking tool, ERP …) with a business API key:
// "Authorization: Bearer sk_live_..." - see CRM -> Website & API in the desktop app.
Route::middleware([ForceJsonResponse::class, 'throttle:120,1'])
    ->prefix('v1/crm')->name('crm.external.')->group(function (): void {
        $read  = AuthenticateCrmApiKey::class . ':crm.leads.read';
        $write = AuthenticateCrmApiKey::class . ':crm.leads.write';

        Route::get('pipelines', [CrmExternalLeadApiController::class, 'pipelines'])->middleware($read)->name('pipelines');

        Route::get  ('leads',                [CrmExternalLeadApiController::class, 'index']) ->middleware($read) ->name('leads.index');
        Route::post ('leads',                [CrmExternalLeadApiController::class, 'store']) ->middleware($write)->name('leads.store');
        Route::get  ('leads/{lead}',         [CrmExternalLeadApiController::class, 'show'])  ->whereNumber('lead')->middleware($read) ->name('leads.show');
        Route::patch('leads/{lead}',         [CrmExternalLeadApiController::class, 'update'])->whereNumber('lead')->middleware($write)->name('leads.update');
        Route::post ('leads/{lead}/status',  [CrmExternalLeadApiController::class, 'status'])->whereNumber('lead')->middleware($write)->name('leads.status');

        Route::get  ('leads/external/{externalId}',        [CrmExternalLeadApiController::class, 'showExternal'])  ->middleware($read) ->name('leads.external.show');
        Route::patch('leads/external/{externalId}',        [CrmExternalLeadApiController::class, 'updateExternal'])->middleware($write)->name('leads.external.update');
        Route::post ('leads/external/{externalId}/status', [CrmExternalLeadApiController::class, 'statusExternal'])->middleware($write)->name('leads.external.status');
    });
