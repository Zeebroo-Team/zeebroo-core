<?php

use Illuminate\Support\Facades\Route;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;
use Modules\Pos\Http\Middleware\PosIdempotency;
use Modules\Pos\Http\Controllers\Api\PosAuthApiController;
use Modules\Pos\Http\Controllers\Api\PosPaymentApiController;
use Modules\Pos\Http\Controllers\Api\PosBusinessesApiController;
use Modules\Pos\Http\Controllers\Api\PosBranchesApiController;
use Modules\Pos\Http\Controllers\Api\PosApiDocsController;
use Modules\Pos\Http\Controllers\Api\PosCatalogApiController;
use Modules\Pos\Http\Controllers\Api\PosCheckoutApiController;
use Modules\Pos\Http\Controllers\Api\PosOnlineBootstrapApiController;
use Modules\Pos\Http\Controllers\Api\PosStockAuditApiController;
use Modules\Pos\Http\Controllers\Api\PosStockTransferApiController;
use Modules\Pos\Http\Controllers\Api\PosProductApiController;
use Modules\Pos\Http\Controllers\Api\PosPurchaseOrderApiController;
use Modules\Pos\Http\Controllers\Api\PosSaleApiController;
use Modules\Pos\Http\Controllers\Api\PosSaleReturnApiController;
use Modules\Pos\Http\Controllers\Api\PosSaleRevertApiController;
use Modules\Pos\Http\Controllers\Api\PosSaleChequeApiController;
use Modules\Pos\Http\Controllers\Api\PosExpenseBillApiController;
use Modules\Pos\Http\Controllers\Api\PosExpenseBillAssignmentApiController;
use Modules\Pos\Http\Controllers\Api\PosAccountApiController;
use Modules\Pos\Http\Controllers\Api\PosFinanceFlowApiController;
use Modules\Pos\Http\Controllers\Api\PosLoanApiController;
use Modules\Pos\Http\Controllers\Api\PosPropertyApiController;
use Modules\Pos\Http\Controllers\Api\PosRentalApiController;
use Modules\Pos\Http\Controllers\Api\PosExpenseInvestmentApiController;
use Modules\Pos\Http\Controllers\Api\PosExpenseModificationApiController;
use Modules\Pos\Http\Controllers\Api\PosBudgetApiController;
use Modules\Pos\Http\Controllers\Api\PosEndOfDayApiController;
use Modules\Pos\Http\Controllers\Api\PosQuotationApiController;
use Modules\Pos\Http\Controllers\Api\PosInvoiceApiController;
use Modules\Pos\Http\Controllers\Api\PosSalesOrderApiController;
use Modules\Pos\Http\Controllers\Api\PosFeatureReviewApiController;
use Modules\Pos\Http\Controllers\Api\PosSettingsApiController;
use Modules\Pos\Http\Controllers\Api\PosInvoiceSetupApiController;
use Modules\Pos\Http\Controllers\Api\PosMediaApiController;
use Modules\Pos\Http\Controllers\Api\PosCustomerApiController;
use Modules\Pos\Http\Controllers\Api\PosCustomerCategoryApiController;
use Modules\Pos\Http\Controllers\Api\PosSupplierApiController;
use Modules\Pos\Http\Controllers\Api\PosSupplierCategoryApiController;
use Modules\Pos\Http\Controllers\Api\PosReturnReasonsApiController;
use Modules\Pos\Http\Controllers\Api\PosGoodsReceiveNoteApiController;
use Modules\Pos\Http\Controllers\Api\PosGrnPermissionApiController;
use Modules\Pos\Http\Controllers\Api\PosGrnChequeApiController;
use Modules\Pos\Http\Controllers\Api\PosProductCategoryApiController;
use Modules\Pos\Http\Controllers\Api\PosProductUnitApiController;
use Modules\Pos\Http\Controllers\Api\PosProductDiscountApiController;
use Modules\Pos\Http\Controllers\Api\PosSaleCampaignApiController;
use Modules\Pos\Http\Controllers\Api\PosGiftCardApiController;
use Modules\Pos\Http\Controllers\Api\PosCouponApiController;
use Modules\Pos\Http\Controllers\Api\PosProductBrandApiController;
use Modules\Pos\Http\Controllers\Api\PosProductCountryApiController;
use Modules\Pos\Http\Controllers\Api\PosFileManagerApiController;
use Modules\Pos\Http\Controllers\Api\PosTodaySummaryApiController;
use Modules\Pos\Http\Controllers\Api\PosExpensesOverviewApiController;
use Modules\Pos\Http\Controllers\Api\PosExpensesBreakdownApiController;
use Modules\Pos\Http\Controllers\Api\PosProfitReportApiController;
use Modules\Pos\Http\Controllers\Api\PosSalesReportApiController;
use Modules\Pos\Http\Controllers\Api\PosPayrollOverviewApiController;
use Modules\Pos\Http\Controllers\Api\PosBusinessFlowSummaryApiController;
use Modules\Pos\Http\Controllers\Api\PosUserManagementApiController;
use Modules\Pos\Http\Controllers\Api\PosBranchManagementApiController;
use Modules\Pos\Http\Controllers\Api\PosRoleManagementApiController;
use Modules\Pos\Http\Controllers\Api\PosCounterApiController;
use Modules\Pos\Http\Controllers\Api\PosRegisterLockApiController;
use Modules\Pos\Http\Controllers\Api\PosCashierApiController;
use Modules\Pos\Http\Controllers\Api\PosNotificationApiController;
use Modules\Pos\Http\Controllers\Api\PosSubscriptionApiController;
use Modules\Pos\Http\Controllers\Api\PosProductRentalApiController;
use Modules\Pos\Http\Controllers\Api\PosOfflineSaleApiController;
use Modules\Pos\Http\Controllers\Api\PosOfflineRecordApiController;
use Modules\Pos\Http\Controllers\Api\PosProductSyncApiController;
use Modules\Pos\Http\Controllers\Api\PosBackupApiController;

Route::prefix('v1/pos')->group(function (): void {
    Route::post('auth/token',             [PosAuthApiController::class, 'token'])->name('auth.token');
    Route::post('auth/web-handoff',       [PosAuthApiController::class, 'webHandoff'])->middleware('throttle:20,1')->name('auth.web-handoff');
    Route::post('auth/google/exchange',   [PosAuthApiController::class, 'googleExchange'])->middleware('throttle:20,1')->name('auth.google.exchange');
    Route::post('auth/register',          [PosAuthApiController::class, 'register'])->name('auth.register');
    Route::post('auth/check-email',       [PosAuthApiController::class, 'checkEmail'])->middleware('throttle:30,1')->name('auth.check-email');
    Route::post('auth/password/forgot',   [PosAuthApiController::class, 'forgotPassword'])->middleware('throttle:5,1')->name('auth.password.forgot');
    Route::post('auth/password/reset',    [PosAuthApiController::class, 'resetPassword'])->middleware('throttle:10,1')->name('auth.password.reset');
    Route::get ('auth/business-categories',[PosAuthApiController::class, 'businessCategories'])->name('auth.business-categories');
    Route::get ('auth/packages',           [PosAuthApiController::class, 'packages'])->name('auth.packages');
    Route::post('cashier/login',          [PosCashierApiController::class, 'login'])->name('cashier.login');
    Route::get('docs', [PosApiDocsController::class, 'index'])->name('pos.docs');
    Route::get('docs/openapi.yaml', [PosApiDocsController::class, 'openapi'])->name('pos.docs.openapi');
    Route::get('docs/openapi.json', [PosApiDocsController::class, 'openapiJson'])->name('pos.docs.openapi.json');
    Route::get('docs/readme', [PosApiDocsController::class, 'readme'])->name('pos.docs.readme');

    // Served through the router (not the `storage/` symlink) so the response can carry
    // CORS headers — Flutter Web's image fetch is cross-origin from the API's own port.
    Route::get('media/business-logos/{business}/{filename}', [PosMediaApiController::class, 'businessLogo'])
        ->where(['business' => '[0-9]+', 'filename' => '[A-Za-z0-9._-]+'])
        ->name('media.business-logo');

    // User profile photos (My Profile modal) — same CORS rationale as business logos.
    Route::get('media/user-avatars/{user}/{filename}', [PosMediaApiController::class, 'userAvatar'])
        ->where(['user' => '[0-9]+', 'filename' => '[A-Za-z0-9._-]+'])
        ->name('media.user-avatar');

    // Generic CORS-safe proxy for any other business-scoped file already stored under the
    // `public` disk (e.g. logos picked via the file manager before the dedicated logo upload
    // endpoint existed) — same rationale as media.business-logo above.
    Route::get('media/business-file/{business}/{path}', [PosMediaApiController::class, 'businessFile'])
        ->where(['business' => '[0-9]+', 'path' => '[A-Za-z0-9._\/-]+'])
        ->name('media.business-file');
});

// PosIdempotency only acts on writes sent with an Idempotency-Key header (desktop offline queue).
// EnsureFeatureInPlan blocks crm/, mail/, developers/ … when the business's package lacks that feature.
Route::middleware(['auth:sanctum', EnsureSubscriptionSettled::class, \Modules\Pos\Http\Middleware\EnsureFeatureInPlan::class, PosIdempotency::class])->prefix('v1/pos')->name('pos.')->group(function (): void {
    Route::get ('auth/me',       [PosAuthApiController::class, 'me'])->name('auth.me')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::put ('auth/profile',  [PosAuthApiController::class, 'updateProfile'])->name('auth.profile.update')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post  ('auth/profile/avatar', [PosAuthApiController::class, 'uploadAvatar'])->name('auth.profile.avatar.upload')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::delete('auth/profile/avatar', [PosAuthApiController::class, 'deleteAvatar'])->name('auth.profile.avatar.delete')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::put ('auth/password', [PosAuthApiController::class, 'updatePassword'])->name('auth.password.update')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('auth/revoke',   [PosAuthApiController::class, 'revoke'])->name('auth.revoke')->withoutMiddleware(EnsureSubscriptionSettled::class);
    // Self-service "Delete account" (mobile Profile screen; Google Play requirement). Works while a payment is overdue too.
    Route::post('auth/account/deletion', [PosAuthApiController::class, 'requestAccountDeletion'])->middleware('throttle:5,1')->name('auth.account.deletion')->withoutMiddleware(EnsureSubscriptionSettled::class);
    // Sign-up email verification: 6-digit code emailed at registration ("Verify your email" banner)
    Route::post('auth/email/verify', [PosAuthApiController::class, 'verifyEmail'])->middleware('throttle:10,1')->name('auth.email.verify')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('auth/email/resend', [PosAuthApiController::class, 'resendEmailVerification'])->middleware('throttle:5,1')->name('auth.email.resend')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('auth/payment/checkout-session', [PosPaymentApiController::class, 'checkoutSession'])->name('auth.payment.checkout-session')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::get ('auth/payment/history',          [PosPaymentApiController::class, 'history'])->name('auth.payment.history')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('auth/payment/subscription/cancel', [PosPaymentApiController::class, 'cancelSubscription'])->name('auth.payment.subscription.cancel')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('auth/payment/subscription/resume', [PosPaymentApiController::class, 'resumeSubscription'])->name('auth.payment.subscription.resume')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::get ('auth/payment/{payment}/status', [PosPaymentApiController::class, 'status'])->name('auth.payment.status')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::get ('auth/payment/{payment}/receipt', [PosPaymentApiController::class, 'receipt'])->name('auth.payment.receipt')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::get ('auth/payment/{payment}',        [PosPaymentApiController::class, 'show'])->name('auth.payment.show')->withoutMiddleware(EnsureSubscriptionSettled::class);
    // Free trial → real plan ("Choose your plan"); must work after the trial expired.
    Route::get ('auth/plan',                     [\Modules\Pos\Http\Controllers\Api\PosPlanApiController::class, 'index'])->name('auth.plan.index')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::get ('auth/plan/{package}/preview',   [\Modules\Pos\Http\Controllers\Api\PosPlanApiController::class, 'preview'])->whereNumber('package')->name('auth.plan.preview')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('auth/plan/trial',               [\Modules\Pos\Http\Controllers\Api\PosPlanApiController::class, 'startTrial'])->name('auth.plan.trial')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('auth/plan/{package}',           [\Modules\Pos\Http\Controllers\Api\PosPlanApiController::class, 'change'])->whereNumber('package')->name('auth.plan.change')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::get ('businesses', [PosBusinessesApiController::class, 'index'])->name('businesses.index')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('businesses', [PosBusinessesApiController::class, 'store'])->name('businesses.store')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::get('online/bootstrap', PosOnlineBootstrapApiController::class)->name('online.bootstrap')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::get('online/branches', PosBranchesApiController::class)->name('online.branches')->withoutMiddleware(EnsureSubscriptionSettled::class);

    Route::get('online/categories', [PosCatalogApiController::class, 'categories'])->name('online.categories');
    Route::get('online/sale-campaigns/products', [PosSaleCampaignApiController::class, 'products'])->name('online.sale-campaigns.products');
    Route::get('online/products', [PosCatalogApiController::class, 'products'])->name('online.products');
    Route::get('online/barcodes/products', [\Modules\Pos\Http\Controllers\Api\PosBarcodeApiController::class, 'products'])->name('online.barcodes.products');
    Route::post('online/barcodes/generate-skus', [\Modules\Pos\Http\Controllers\Api\PosBarcodeApiController::class, 'generateSkus'])->name('online.barcodes.generate-skus');
    // Mobile app "Offline products" cache sync (read-only, mobile-only)
    Route::get('online/products/sync-index', [PosProductSyncApiController::class, 'index'])->name('online.products.sync-index');
    Route::get('online/products/by-ids', [PosProductSyncApiController::class, 'byIds'])->name('online.products.by-ids');
    Route::get('online/products/{id}', [PosCatalogApiController::class, 'show'])->where('id', '[0-9]+')->name('online.products.show');
    Route::get  ('online/products/{id}/stock-history',                       [PosCatalogApiController::class, 'stockHistory'])->where('id', '[0-9]+')->name('online.products.stock-history');
    Route::patch('online/products/{id}/stock-layers/{layerId}/selling-price',   [PosCatalogApiController::class, 'updateLayerSellingPrice'])->where(['id' => '[0-9]+', 'layerId' => '[0-9]+'])->name('online.products.stock-layers.selling-price');
    Route::patch('online/products/{id}/stock-layers/{layerId}/wholesale-price', [PosCatalogApiController::class, 'updateLayerWholesalePrice'])->where(['id' => '[0-9]+', 'layerId' => '[0-9]+'])->name('online.products.stock-layers.wholesale-price');
    Route::patch('online/products/{id}/stock-layers/{layerId}/cost-price',      [PosCatalogApiController::class, 'updateLayerCostPrice'])->where(['id' => '[0-9]+', 'layerId' => '[0-9]+'])->name('online.products.stock-layers.cost-price');
    Route::patch('online/products/{id}/stock-layers/{layerId}/barcode',         [PosCatalogApiController::class, 'updateLayerBarcode'])->where(['id' => '[0-9]+', 'layerId' => '[0-9]+'])->name('online.products.stock-layers.barcode');
    Route::get('online/products/{id}/sales-chart', \Modules\Pos\Http\Controllers\Api\PosProductSalesChartApiController::class)->where('id', '[0-9]+')->name('online.products.sales-chart');
    Route::get('online/products/sku/{sku}', [PosCatalogApiController::class, 'productBySku'])->name('online.products.sku');
    Route::get   ('online/products/{id}/variants',             [\Modules\Pos\Http\Controllers\Api\PosProductVariantApiController::class, 'index'])  ->where('id', '[0-9]+')->name('online.products.variants.index');
    Route::put   ('online/products/{id}/variants',             [\Modules\Pos\Http\Controllers\Api\PosProductVariantApiController::class, 'sync'])   ->where('id', '[0-9]+')->name('online.products.variants.sync');
    Route::delete('online/products/{id}/variants/{variantId}', [\Modules\Pos\Http\Controllers\Api\PosProductVariantApiController::class, 'destroy'])->where(['id' => '[0-9]+', 'variantId' => '[0-9]+'])->name('online.products.variants.destroy');
    Route::post('online/products/{id}/backfill-batch-skus',[PosCatalogApiController::class, 'backfillBatchSkus'])->where('id', '[0-9]+')->name('online.products.backfill-batch-skus');

    // Serial number tracking (serial-tracked products)
    Route::get   ('online/products/{id}/serials',            [\Modules\Pos\Http\Controllers\Api\PosProductSerialApiController::class, 'index'])  ->where('id', '[0-9]+')->name('online.products.serials.index');
    Route::post  ('online/products/{id}/serials',            [\Modules\Pos\Http\Controllers\Api\PosProductSerialApiController::class, 'store'])  ->where('id', '[0-9]+')->name('online.products.serials.store');
    Route::delete('online/products/{id}/serials/{serialId}', [\Modules\Pos\Http\Controllers\Api\PosProductSerialApiController::class, 'destroy'])->where(['id' => '[0-9]+', 'serialId' => '[0-9]+'])->name('online.products.serials.destroy');
    Route::get   ('online/serials/in-stock',                 [\Modules\Pos\Http\Controllers\Api\PosProductSerialApiController::class, 'inStock'])->name('online.serials.in-stock');
    Route::get   ('online/serials/lookup',                   [\Modules\Pos\Http\Controllers\Api\PosProductSerialApiController::class, 'lookup']) ->name('online.serials.lookup');
    Route::get   ('online/serials/conflicts',                [\Modules\Pos\Http\Controllers\Api\PosProductSerialApiController::class, 'conflicts'])->name('online.serials.conflicts');
    Route::post  ('online/serials/conflicts/{saleItemId}',   [\Modules\Pos\Http\Controllers\Api\PosProductSerialApiController::class, 'resolveConflict'])->where('saleItemId', '[0-9]+')->name('online.serials.conflicts.resolve');

    Route::post('online/products',        [PosProductApiController::class, 'store']  )->name('online.products.store');
    Route::post('online/products/import', [PosProductApiController::class, 'import'] )->name('online.products.import');
    Route::post('online/products/import/check-skus', [PosProductApiController::class, 'importCheckSkus'])->name('online.products.import.check-skus');
    Route::get ('online/products/export', [PosProductApiController::class, 'export'] )->name('online.products.export');
    Route::patch('online/products/{product}', [PosProductApiController::class, 'update'])->name('online.products.update');
    Route::post('online/products/{product}/quick-setup', [PosProductApiController::class, 'quickSetup'])->name('online.products.quick-setup');
    Route::delete('online/products/{product}', [PosProductApiController::class, 'destroy'])->name('online.products.destroy');
    Route::get('online/file-manager', [PosFileManagerApiController::class, 'browse'])->name('online.file-manager.browse');
    Route::post('online/file-manager/upload', [PosFileManagerApiController::class, 'upload'])->name('online.file-manager.upload');
    // File Manager modal (profile menu) — folders + delete
    Route::post  ('online/file-manager/folders',          [PosFileManagerApiController::class, 'storeFolder'])->name('online.file-manager.folders.store');
    Route::delete('online/file-manager/folders/{folder}', [PosFileManagerApiController::class, 'destroyFolder'])->where('folder', '[0-9]+')->name('online.file-manager.folders.destroy');
    Route::delete('online/file-manager/{file}',           [PosFileManagerApiController::class, 'destroy'])->where('file', '[0-9]+')->name('online.file-manager.destroy');
    Route::post('online/checkout', [PosCheckoutApiController::class, 'store'])->name('online.checkout');

    Route::get('online/features', [PosSettingsApiController::class, 'features'])->name('online.features');
    Route::put('online/features', [PosSettingsApiController::class, 'updateFeatures'])->name('online.features.update');
    Route::get('features/reviews/summary', [PosFeatureReviewApiController::class, 'summary'])->name('features.reviews.summary');
    Route::get('features/{key}/reviews', [PosFeatureReviewApiController::class, 'index'])->name('features.reviews.index');
    Route::post('features/{key}/reviews', [PosFeatureReviewApiController::class, 'store'])->name('features.reviews.store');
    Route::get('online/sync-status', [PosSettingsApiController::class, 'syncStatus'])->name('online.sync-status');
    Route::get('online/settings', [PosSettingsApiController::class, 'show'])->name('online.settings.show');
    Route::put('online/settings', [PosSettingsApiController::class, 'update'])->name('online.settings.update');
    Route::patch('online/settings', [PosSettingsApiController::class, 'update']);
    Route::post('online/settings/logo', [PosSettingsApiController::class, 'updateLogo'])->name('online.settings.logo.update');
    // Customer display (second monitor facing the customer): design, slideshow and screen pictures / videos
    Route::get ('customer-display',       [\Modules\Pos\Http\Controllers\Api\PosCustomerDisplayApiController::class, 'show'])       ->name('customer-display.show');
    Route::put ('customer-display',       [\Modules\Pos\Http\Controllers\Api\PosCustomerDisplayApiController::class, 'update'])     ->name('customer-display.update');
    Route::post('customer-display/media', [\Modules\Pos\Http\Controllers\Api\PosCustomerDisplayApiController::class, 'uploadMedia'])->name('customer-display.media');
    // Custom Form Manager (account menu): forms for installments, job orders, bookings and customers + built-in templates
    Route::get   ('custom-forms',                  [\Modules\Pos\Http\Controllers\Api\PosCustomFormApiController::class, 'index'])                         ->name('custom-forms.index');
    Route::post  ('custom-forms',                  [\Modules\Pos\Http\Controllers\Api\PosCustomFormApiController::class, 'store'])                         ->name('custom-forms.store');
    Route::get   ('custom-forms/{form}',           [\Modules\Pos\Http\Controllers\Api\PosCustomFormApiController::class, 'show'])     ->whereNumber('form')->name('custom-forms.show');
    Route::put   ('custom-forms/{form}',           [\Modules\Pos\Http\Controllers\Api\PosCustomFormApiController::class, 'update'])   ->whereNumber('form')->name('custom-forms.update');
    Route::post  ('custom-forms/{form}/duplicate', [\Modules\Pos\Http\Controllers\Api\PosCustomFormApiController::class, 'duplicate'])->whereNumber('form')->name('custom-forms.duplicate');
    Route::delete('custom-forms/{form}',           [\Modules\Pos\Http\Controllers\Api\PosCustomFormApiController::class, 'destroy'])  ->whereNumber('form')->name('custom-forms.destroy');

    // Installment sales (desktop POS → Installments, Sales → Installments)
    Route::get   ('installments',                  [\Modules\Pos\Http\Controllers\Api\PosInstallmentApiController::class, 'index'])                        ->name('installments.index');
    Route::post  ('installments',                  [\Modules\Pos\Http\Controllers\Api\PosInstallmentApiController::class, 'store'])                        ->name('installments.store');
    Route::get   ('installments/offline',          [\Modules\Pos\Http\Controllers\Api\PosInstallmentApiController::class, 'offline'])                      ->name('installments.offline');
    Route::get   ('installments/{plan}',           [\Modules\Pos\Http\Controllers\Api\PosInstallmentApiController::class, 'show'])     ->whereNumber('plan')->name('installments.show');
    Route::post  ('installments/{plan}/payments',  [\Modules\Pos\Http\Controllers\Api\PosInstallmentApiController::class, 'pay'])      ->whereNumber('plan')->name('installments.payments.store');
    Route::get('online/invoice-setup', [PosInvoiceSetupApiController::class, 'show'])->name('online.invoice-setup.show');
    Route::put('online/invoice-setup', [PosInvoiceSetupApiController::class, 'update'])->name('online.invoice-setup.update');
    Route::patch('online/invoice-setup', [PosInvoiceSetupApiController::class, 'update']);

    // Database Backup & Import (profile menu) — export selected sections / full business to a zip,
    // and restore one through a chunked upload → validate → step-wise run flow with progress.
    Route::get   ('backup/summary',                          [PosBackupApiController::class, 'summary'])->name('backup.summary');
    Route::post  ('backup/exports',                          [PosBackupApiController::class, 'export'])->name('backup.exports.store');
    Route::get   ('backup/exports/{token}/download',         [PosBackupApiController::class, 'download'])->where('token', '[a-z0-9]{40}')->name('backup.exports.download');
    Route::post  ('backup/imports',                          [PosBackupApiController::class, 'startImport'])->name('backup.imports.store');
    Route::get   ('backup/imports/{import}',                 [PosBackupApiController::class, 'showImport'])->where('import', '[a-z0-9]{32}')->name('backup.imports.show');
    Route::delete('backup/imports/{import}',                 [PosBackupApiController::class, 'cancelImport'])->where('import', '[a-z0-9]{32}')->name('backup.imports.cancel');
    Route::post  ('backup/imports/{import}/chunk',           [PosBackupApiController::class, 'uploadChunk'])->where('import', '[a-z0-9]{32}')->name('backup.imports.chunk');
    Route::post  ('backup/imports/{import}/validate',        [PosBackupApiController::class, 'validateImport'])->where('import', '[a-z0-9]{32}')->name('backup.imports.validate');
    Route::post  ('backup/imports/{import}/run',             [PosBackupApiController::class, 'runImport'])->where('import', '[a-z0-9]{32}')->name('backup.imports.run');
    Route::get   ('backup/imports/{import}/safety-download', [PosBackupApiController::class, 'downloadSafety'])->where('import', '[a-z0-9]{32}')->name('backup.imports.safety');

    // Invoices
    Route::get   ('invoices',                          [PosInvoiceApiController::class, 'index']          )->name('invoices.index');
    Route::post  ('invoices',                          [PosInvoiceApiController::class, 'store']          )->name('invoices.store');
    Route::get   ('invoices/{invoice}',                [PosInvoiceApiController::class, 'show']           )->name('invoices.show');
    Route::patch ('invoices/{invoice}',                [PosInvoiceApiController::class, 'update']         )->name('invoices.update');
    Route::post  ('invoices/{invoice}/enable-share',    [PosInvoiceApiController::class, 'enableShare']    )->name('invoices.enable-share');
    Route::post  ('invoices/{invoice}/mark-sent',      [PosInvoiceApiController::class, 'markSent']       )->name('invoices.mark-sent');
    Route::post  ('invoices/{invoice}/mark-paid',      [PosInvoiceApiController::class, 'markPaid']       )->name('invoices.mark-paid');
    Route::post  ('invoices/{invoice}/mark-overdue',   [PosInvoiceApiController::class, 'markOverdue']    )->name('invoices.mark-overdue');
    Route::post  ('invoices/{invoice}/cancel',         [PosInvoiceApiController::class, 'cancel']         )->name('invoices.cancel');
    Route::delete('invoices/{invoice}',                [PosInvoiceApiController::class, 'destroy']        )->name('invoices.destroy');

    // Quotations
    Route::get   ('quotation-setup',                   [\Modules\Pos\Http\Controllers\Api\PosQuotationSetupApiController::class, 'show']  )->name('quotation-setup.show');
    Route::put   ('quotation-setup',                   [\Modules\Pos\Http\Controllers\Api\PosQuotationSetupApiController::class, 'update'])->name('quotation-setup.update');
    Route::get   ('quotations',                        [PosQuotationApiController::class, 'index']        )->name('quotations.index');
    Route::post  ('quotations',                        [PosQuotationApiController::class, 'store']        )->name('quotations.store');
    Route::get   ('quotations/{quotation}',            [PosQuotationApiController::class, 'show']         )->name('quotations.show');
    Route::patch ('quotations/{quotation}',            [PosQuotationApiController::class, 'update']       )->name('quotations.update');
    Route::post  ('quotations/{quotation}/mark-sent',  [PosQuotationApiController::class, 'markSent']     )->name('quotations.mark-sent');
    Route::post  ('quotations/{quotation}/accept',     [PosQuotationApiController::class, 'markAccepted'] )->name('quotations.accept');
    Route::post  ('quotations/{quotation}/reject',     [PosQuotationApiController::class, 'markRejected'] )->name('quotations.reject');
    Route::delete('quotations/{quotation}',            [PosQuotationApiController::class, 'destroy']      )->name('quotations.destroy');

    // Sales Orders
    Route::get   ('sales-orders',                            [PosSalesOrderApiController::class, 'index']   )->name('sales-orders.index');
    Route::post  ('sales-orders',                            [PosSalesOrderApiController::class, 'store']   )->name('sales-orders.store');
    Route::get   ('sales-orders/{salesOrder}',               [PosSalesOrderApiController::class, 'show']    )->name('sales-orders.show');
    Route::patch ('sales-orders/{salesOrder}',               [PosSalesOrderApiController::class, 'update']  )->name('sales-orders.update');
    Route::post  ('sales-orders/{salesOrder}/confirm',       [PosSalesOrderApiController::class, 'confirm'] )->name('sales-orders.confirm');
    Route::post  ('sales-orders/{salesOrder}/process',       [PosSalesOrderApiController::class, 'process'] )->name('sales-orders.process');
    Route::post  ('sales-orders/{salesOrder}/complete',      [PosSalesOrderApiController::class, 'complete'])->name('sales-orders.complete');
    Route::post  ('sales-orders/{salesOrder}/cancel',        [PosSalesOrderApiController::class, 'cancel']  )->name('sales-orders.cancel');
    Route::delete('sales-orders/{salesOrder}',               [PosSalesOrderApiController::class, 'destroy'] )->name('sales-orders.destroy');

    // Customer Subscriptions
    Route::get   ('subscriptions',                            [PosSubscriptionApiController::class, 'index'] )->name('subscriptions.index');
    Route::get   ('subscriptions/{subscription}',              [PosSubscriptionApiController::class, 'show']  )->name('subscriptions.show');
    Route::post  ('subscriptions/{subscription}/cancel',       [PosSubscriptionApiController::class, 'cancel'])->name('subscriptions.cancel');
    Route::post  ('subscriptions/{subscription}/pause',        [PosSubscriptionApiController::class, 'pause'] )->name('subscriptions.pause');
    Route::post  ('subscriptions/{subscription}/resume',       [PosSubscriptionApiController::class, 'resume'])->name('subscriptions.resume');
    Route::post  ('subscriptions/{subscription}/renew',        [PosSubscriptionApiController::class, 'renew'] )->name('subscriptions.renew');
    Route::post  ('subscriptions/{subscription}/notify',       [PosSubscriptionApiController::class, 'notify'])->name('subscriptions.notify');

    // Product Rentals
    Route::get   ('product-rentals',                        [PosProductRentalApiController::class, 'index'] )->name('product-rentals.index');
    Route::get   ('product-rentals/{productRental}',        [PosProductRentalApiController::class, 'show']  )->name('product-rentals.show');
    Route::post  ('product-rentals/{productRental}/return', [PosProductRentalApiController::class, 'return'])->name('product-rentals.return');

    Route::get ('eod',            [PosEndOfDayApiController::class,    'status'])->name('eod.status');
    Route::post('eod/settle',     [PosEndOfDayApiController::class,    'settle'])->name('eod.settle');

    Route::get ('cash-drawer',          [\Modules\Pos\Http\Controllers\Api\PosCashDrawerApiController::class, 'status'])  ->name('cash-drawer.status');
    Route::post('cash-drawer/open',     [\Modules\Pos\Http\Controllers\Api\PosCashDrawerApiController::class, 'open'])    ->name('cash-drawer.open');
    Route::post('cash-drawer/withdraw', [\Modules\Pos\Http\Controllers\Api\PosCashDrawerApiController::class, 'withdraw'])->name('cash-drawer.withdraw');
    Route::get ('today-summary',      [PosTodaySummaryApiController::class, 'show'])->name('today-summary');
    Route::get ('expenses/overview',  [PosExpensesOverviewApiController::class, 'show'])->name('expenses.overview');
    Route::get ('expenses/breakdown', [PosExpensesBreakdownApiController::class, 'show'])->name('expenses.breakdown');
    Route::get ('profit-report',      [PosProfitReportApiController::class,     'show'])->name('profit-report');
    Route::get ('reports/sales',      [PosSalesReportApiController::class,      'show'])->name('reports.sales');
    Route::get ('reports/sales/products',  [PosSalesReportApiController::class, 'products'])->name('reports.sales.products');
    Route::get ('reports/sales/customers', [PosSalesReportApiController::class, 'customers'])->name('reports.sales.customers');
    Route::get ('payroll-overview',   [PosPayrollOverviewApiController::class,  'show'])->name('payroll-overview');
    Route::get ('business-flow/summary', [PosBusinessFlowSummaryApiController::class, 'show'])->name('business-flow.summary');

    Route::get  ('sales',                  [PosSaleApiController::class, 'index']          )->name('sales.index');
    Route::post ('sales',                  [PosSaleApiController::class, 'store']          )->name('sales.store');
    // Mobile app: upload a sale recorded offline (idempotent via client_uuid)
    Route::post ('sales/offline',          [PosOfflineSaleApiController::class, 'store']   )->name('sales.offline');
    // Mobile app: upload customers and expenses recorded offline (idempotent via client_uuid)
    Route::post ('customers/offline',      [PosOfflineRecordApiController::class, 'storeCustomer'])->name('customers.offline');
    Route::post ('expenses/offline',       [PosOfflineRecordApiController::class, 'storeExpense'] )->name('expenses.offline');
    Route::get  ('sales/history',          [PosSaleApiController::class, 'history']         )->name('sales.history');
    Route::get  ('sales/pending-credits',  [PosSaleApiController::class, 'pendingCredits']  )->name('sales.pending-credits');
    // Sales → Report window: one report per Sales tab, previewed and saved as PDF / CSV (SalesTabReportService)
    $salesReports = implode('|', array_keys(\Modules\Pos\Services\SalesTabReportService::REPORTS));
    Route::get  ('sales/reports/{report}',     [\Modules\Pos\Http\Controllers\Api\PosSalesTabReportApiController::class, 'show'])->where('report', $salesReports)->name('sales.reports.show');
    Route::get  ('sales/reports/{report}/pdf', [\Modules\Pos\Http\Controllers\Api\PosSalesTabReportApiController::class, 'pdf']) ->where('report', $salesReports)->name('sales.reports.pdf');
    Route::get  ('sales/reports/{report}/csv', [\Modules\Pos\Http\Controllers\Api\PosSalesTabReportApiController::class, 'csv']) ->where('report', $salesReports)->name('sales.reports.csv');
    Route::get  ('sales/reports/{report}/record/{id}', [\Modules\Pos\Http\Controllers\Api\PosSalesTabReportApiController::class, 'record'])
        ->where(['report' => $salesReports, 'id' => '[0-9]+|\d{4}-\d{2}-\d{2}'])->name('sales.reports.record');
    Route::get  ('sales/{sale}',           [PosSaleApiController::class, 'show']            )->name('sales.show');
    Route::post ('sales/{sale}/void',      [PosSaleApiController::class, 'void']            )->name('sales.void');
    Route::post ('sales/{sale}/return',    [PosSaleReturnApiController::class, 'store']     )->name('sales.return');
    // Revert a bill entered by mistake (voids it, restores stock & money, stores the reason)
    Route::post ('sales/{sale}/revert',    [PosSaleRevertApiController::class, 'store']     )->name('sales.revert');
    Route::get  ('sale-reverts',           [PosSaleRevertApiController::class, 'index']     )->name('sale-reverts.index');
    Route::get  ('sale-reverts/reasons',   [PosSaleRevertApiController::class, 'reasons']   )->name('sale-reverts.reasons');
    Route::get  ('sale-reverts/{saleRevert}', [PosSaleRevertApiController::class, 'show']   )->name('sale-reverts.show');
    // Customer cheques taken at checkout — claim deposits the money, bounce records a returned cheque
    Route::get  ('sale-cheques',                    [PosSaleChequeApiController::class, 'index'] )->name('sale-cheques.index');
    Route::get  ('sale-cheques/{saleCheque}',       [PosSaleChequeApiController::class, 'show']  )->name('sale-cheques.show');
    Route::post ('sale-cheques/{saleCheque}/claim', [PosSaleChequeApiController::class, 'claim'] )->name('sale-cheques.claim');
    Route::post ('sale-cheques/{saleCheque}/bounce',[PosSaleChequeApiController::class, 'bounce'])->name('sale-cheques.bounce');
    Route::get  ('sale-returns',           [PosSaleReturnApiController::class, 'index']     )->name('sale-returns.index');
    Route::get  ('sale-returns/{saleReturn}', [PosSaleReturnApiController::class, 'show']   )->name('sale-returns.show');
    Route::get('online/return-reasons', [PosReturnReasonsApiController::class, 'index'])->name('online.return-reasons');

    // Product Units
    Route::get('units', [PosProductUnitApiController::class, 'index'])->name('units.index');
    Route::post('units', [PosProductUnitApiController::class, 'store'])->name('units.store');
    Route::patch('units/{productUnit}', [PosProductUnitApiController::class, 'update'])->name('units.update');
    Route::delete('units/{productUnit}', [PosProductUnitApiController::class, 'destroy'])->name('units.destroy');

    // Product variant attributes (Color, Size ...) and their values
    Route::get   ('product-attributes',              [\Modules\Pos\Http\Controllers\Api\PosProductAttributeApiController::class, 'index'])      ->name('product-attributes.index');
    Route::post  ('product-attributes/suggest-code', [\Modules\Pos\Http\Controllers\Api\PosProductAttributeApiController::class, 'suggestCode'])->name('product-attributes.suggest-code');
    Route::get   ('product-attributes/{attribute}/products', [\Modules\Pos\Http\Controllers\Api\PosProductAttributeApiController::class, 'products'])->whereNumber('attribute')->name('product-attributes.products');
    Route::post  ('product-attributes',              [\Modules\Pos\Http\Controllers\Api\PosProductAttributeApiController::class, 'store'])      ->name('product-attributes.store');
    Route::patch ('product-attributes/{attribute}',  [\Modules\Pos\Http\Controllers\Api\PosProductAttributeApiController::class, 'update'])     ->whereNumber('attribute')->name('product-attributes.update');
    Route::delete('product-attributes/{attribute}',  [\Modules\Pos\Http\Controllers\Api\PosProductAttributeApiController::class, 'destroy'])    ->whereNumber('attribute')->name('product-attributes.destroy');

    // Product Brands
    Route::get('brands', [PosProductBrandApiController::class, 'index'])->name('brands.index');
    Route::post('brands', [PosProductBrandApiController::class, 'store'])->name('brands.store');
    Route::patch('brands/{brand}', [PosProductBrandApiController::class, 'update'])->name('brands.update');
    Route::delete('brands/{brand}', [PosProductBrandApiController::class, 'destroy'])->name('brands.destroy');

    // Product Countries (Country of Origin / Country of Manufacture)
    Route::get('product-countries', [PosProductCountryApiController::class, 'index'])->name('product-countries.index');
    Route::post('product-countries', [PosProductCountryApiController::class, 'store'])->name('product-countries.store');
    Route::patch('product-countries/{country}', [PosProductCountryApiController::class, 'update'])->whereNumber('country')->name('product-countries.update');
    Route::delete('product-countries/{country}', [PosProductCountryApiController::class, 'destroy'])->whereNumber('country')->name('product-countries.destroy');

    // Product Discounts
    Route::get('discounts', [PosProductDiscountApiController::class, 'index'])->name('discounts.index');
    Route::get('discounts/product-options', [PosProductDiscountApiController::class, 'productOptions'])->name('discounts.product-options');
    Route::post('discounts', [PosProductDiscountApiController::class, 'store'])->name('discounts.store');
    Route::patch('discounts/{discount}', [PosProductDiscountApiController::class, 'update'])->name('discounts.update');
    Route::delete('discounts/{discount}', [PosProductDiscountApiController::class, 'destroy'])->name('discounts.destroy');

    // Sale Campaigns
    Route::get   ('sale-campaigns',            [PosSaleCampaignApiController::class, 'index'])  ->name('sale-campaigns.index');
    Route::get   ('sale-campaigns/{campaign}', [PosSaleCampaignApiController::class, 'show'])   ->name('sale-campaigns.show');
    Route::post  ('sale-campaigns',            [PosSaleCampaignApiController::class, 'store'])  ->name('sale-campaigns.store');
    Route::patch ('sale-campaigns/{campaign}', [PosSaleCampaignApiController::class, 'update']) ->name('sale-campaigns.update');
    Route::delete('sale-campaigns/{campaign}', [PosSaleCampaignApiController::class, 'destroy'])->name('sale-campaigns.destroy');

    // Gift Cards
    Route::get   ('gift-cards',                [PosGiftCardApiController::class, 'index'])       ->name('gift-cards.index');
    Route::get   ('gift-cards/generate-code',  [PosGiftCardApiController::class, 'generateCode'])->name('gift-cards.generate-code');
    Route::get   ('gift-cards/lookup',         [PosGiftCardApiController::class, 'lookup'])      ->name('gift-cards.lookup');
    Route::post  ('gift-cards',                [PosGiftCardApiController::class, 'store'])       ->name('gift-cards.store');
    Route::get   ('gift-cards/{giftCard}',     [PosGiftCardApiController::class, 'show'])        ->whereNumber('giftCard')->name('gift-cards.show');
    Route::patch ('gift-cards/{giftCard}',     [PosGiftCardApiController::class, 'update'])      ->whereNumber('giftCard')->name('gift-cards.update');
    Route::delete('gift-cards/{giftCard}',     [PosGiftCardApiController::class, 'destroy'])     ->whereNumber('giftCard')->name('gift-cards.destroy');
    Route::get   ('gift-card-groups',               [PosGiftCardApiController::class, 'groups'])      ->name('gift-card-groups.index');
    Route::get   ('gift-card-groups/{group}',       [PosGiftCardApiController::class, 'showGroup'])   ->whereNumber('group')->name('gift-card-groups.show');
    Route::patch ('gift-card-groups/{group}',       [PosGiftCardApiController::class, 'updateGroup']) ->whereNumber('group')->name('gift-card-groups.update');
    Route::delete('gift-card-groups/{group}',       [PosGiftCardApiController::class, 'destroyGroup'])->whereNumber('group')->name('gift-card-groups.destroy');
    Route::post  ('gift-card-groups/{group}/cards', [PosGiftCardApiController::class, 'addCards'])    ->whereNumber('group')->name('gift-card-groups.cards.store');

    // Coupons — one shared code per coupon, redeemable `quantity` times
    Route::get   ('coupons',               [PosCouponApiController::class, 'index'])       ->name('coupons.index');
    Route::get   ('coupons/generate-code', [PosCouponApiController::class, 'generateCode'])->name('coupons.generate-code');
    Route::get   ('coupons/lookup',        [PosCouponApiController::class, 'lookup'])      ->name('coupons.lookup');
    Route::post  ('coupons',               [PosCouponApiController::class, 'store'])       ->name('coupons.store');
    Route::get   ('coupons/{coupon}',      [PosCouponApiController::class, 'show'])        ->whereNumber('coupon')->name('coupons.show');
    Route::patch ('coupons/{coupon}',      [PosCouponApiController::class, 'update'])      ->whereNumber('coupon')->name('coupons.update');
    Route::delete('coupons/{coupon}',      [PosCouponApiController::class, 'destroy'])     ->whereNumber('coupon')->name('coupons.destroy');

    // Product Categories
    Route::get ('categories',              [PosProductCategoryApiController::class, 'index'])->name('categories.index');
    Route::get ('categories/parent-options',[PosProductCategoryApiController::class, 'parentOptions'])->name('categories.parent-options');
    Route::post('categories/generate-ai', [PosProductCategoryApiController::class, 'generateAi'])->name('categories.generate-ai');
    Route::post('categories',             [PosProductCategoryApiController::class, 'store'])->name('categories.store');
    Route::patch('categories/{category}', [PosProductCategoryApiController::class, 'update'])->name('categories.update');
    Route::delete('categories/{category}',[PosProductCategoryApiController::class, 'destroy'])->name('categories.destroy');

    Route::get('cheques', [PosGrnChequeApiController::class, 'index'])->name('cheques.index');
    Route::post('cheques/{cheque}/clear', [PosGrnChequeApiController::class, 'clear'])->name('cheques.clear');

    Route::get ('grn-permissions',     [PosGrnPermissionApiController::class, 'show'])  ->name('grn-permissions.show');
    Route::put ('grn-permissions',     [PosGrnPermissionApiController::class, 'update'])->name('grn-permissions.update');

    // Inventory → Print Setup: how purchase orders and GRNs print
    Route::get ('purchase-print-setup', [\Modules\Pos\Http\Controllers\Api\PosPurchasePrintSetupApiController::class, 'show'])  ->name('purchase-print-setup.show');
    Route::put ('purchase-print-setup', [\Modules\Pos\Http\Controllers\Api\PosPurchasePrintSetupApiController::class, 'update'])->name('purchase-print-setup.update');

    Route::get('grns', [PosGoodsReceiveNoteApiController::class, 'index'])->name('grns.index');
    Route::post('grns', [PosGoodsReceiveNoteApiController::class, 'storeDirect'])->name('grns.store-direct');
    Route::get('grns/{grn}', [PosGoodsReceiveNoteApiController::class, 'show'])->name('grns.show');
    Route::post('grns/{grn}/pay',     [PosGoodsReceiveNoteApiController::class, 'pay'])    ->name('grns.pay');
    Route::post('grns/{grn}/approve', [PosGoodsReceiveNoteApiController::class, 'approve'])->name('grns.approve');
    Route::post('grns/{grn}/reject',  [PosGoodsReceiveNoteApiController::class, 'reject']) ->name('grns.reject');
    Route::get('purchase-orders/{purchase}/grn-form', [PosGoodsReceiveNoteApiController::class, 'createForm'])->name('grns.create-form');
    Route::post('purchase-orders/{purchase}/grns', [PosGoodsReceiveNoteApiController::class, 'store'])->name('grns.store');

    Route::get('customers', [PosCustomerApiController::class, 'index'])->name('customers.index');
    Route::post('customers', [PosCustomerApiController::class, 'store'])->name('customers.store');
    Route::post('customers/import', [PosCustomerApiController::class, 'import'])->name('customers.import');
    Route::post('customers/import/preview', [PosCustomerApiController::class, 'importPreview'])->name('customers.import.preview');
    Route::get('customers/industries', [PosCustomerApiController::class, 'industries'])->name('customers.industries');
    Route::get('customers/duplicates',[PosCustomerApiController::class, 'duplicates'])->name('customers.duplicates');
    // Desktop offline mode: full customer list download (read-only)
    Route::get('customers/offline-sync', [PosCustomerApiController::class, 'offlineSync'])->name('customers.offline-sync');
    Route::get('customers/{customer}', [PosCustomerApiController::class, 'show'])->name('customers.show');
    Route::patch('customers/{customer}', [PosCustomerApiController::class, 'update'])->name('customers.update');
    Route::delete('customers/{customer}', [PosCustomerApiController::class, 'destroy'])->name('customers.destroy');
    Route::get('customers/{customer}/subscriptions', [PosSubscriptionApiController::class, 'forCustomer'])->name('customers.subscriptions.index');
    Route::get('customers/{customer}/warranties', [PosCustomerApiController::class, 'warranties'])->name('customers.warranties.index');
    Route::get('customers/{customer}/credit-sales', [PosCustomerApiController::class, 'creditSales'])->name('customers.credit-sales.index');
    Route::post('customers/{customer}/credit-payments', [PosCustomerApiController::class, 'creditPayment'])->name('customers.credit-payments.store');

    Route::get('customer-categories', [PosCustomerCategoryApiController::class, 'index'])->name('customer-categories.index');
    Route::post('customer-categories', [PosCustomerCategoryApiController::class, 'store'])->name('customer-categories.store');
    Route::patch('customer-categories/{category}', [PosCustomerCategoryApiController::class, 'update'])->name('customer-categories.update');
    Route::delete('customer-categories/{category}', [PosCustomerCategoryApiController::class, 'destroy'])->name('customer-categories.destroy');

    Route::get('suppliers', [PosSupplierApiController::class, 'index'])->name('suppliers.index');
    Route::post('suppliers', [PosSupplierApiController::class, 'store'])->name('suppliers.store');
    Route::post('suppliers/import', [PosSupplierApiController::class, 'import'])->name('suppliers.import');
    Route::get('suppliers/{supplier}', [PosSupplierApiController::class, 'show'])->name('suppliers.show');
    Route::get('suppliers/{supplier}/goods-receive', [PosSupplierApiController::class, 'goodsReceive'])->name('suppliers.goods-receive');
    Route::get('suppliers/{supplier}/cheques', [PosSupplierApiController::class, 'cheques'])->name('suppliers.cheques');
    Route::patch('suppliers/{supplier}', [PosSupplierApiController::class, 'update'])->name('suppliers.update');
    Route::delete('suppliers/{supplier}', [PosSupplierApiController::class, 'destroy'])->name('suppliers.destroy');

    Route::get('supplier-categories', [PosSupplierCategoryApiController::class, 'index'])->name('supplier-categories.index');
    Route::post('supplier-categories', [PosSupplierCategoryApiController::class, 'store'])->name('supplier-categories.store');
    Route::patch('supplier-categories/{category}', [PosSupplierCategoryApiController::class, 'update'])->name('supplier-categories.update');
    Route::delete('supplier-categories/{category}', [PosSupplierCategoryApiController::class, 'destroy'])->name('supplier-categories.destroy');

    Route::get('purchase-orders', [PosPurchaseOrderApiController::class, 'index'])->name('purchase-orders.index');
    Route::post('purchase-orders', [PosPurchaseOrderApiController::class, 'store'])->name('purchase-orders.store');
    Route::get('purchase-orders/{purchase}', [PosPurchaseOrderApiController::class, 'show'])->name('purchase-orders.show');
    Route::post('purchase-orders/{purchase}/place', [PosPurchaseOrderApiController::class, 'placeOrder'])->name('purchase-orders.place');
    Route::post('purchase-orders/{purchase}/receive', [PosPurchaseOrderApiController::class, 'receive'])->name('purchase-orders.receive');
    Route::post('purchase-orders/{purchase}/cancel', [PosPurchaseOrderApiController::class, 'cancel'])->name('purchase-orders.cancel');

    Route::post('expenses/bills/scan', \Modules\Pos\Http\Controllers\Api\PosExpenseBillScanApiController::class)
        ->middleware('throttle:10,1')->name('expenses.bills.scan');
    Route::post('expenses/bills', [PosExpenseBillApiController::class, 'store'])->name('expenses.bills.store');
    Route::get('expenses/bills', [\Modules\Pos\Http\Controllers\Api\PosExpenseBillListApiController::class, 'index'])->name('expenses.bills.index');
    Route::get('expenses/bills/{bill}', [PosExpenseBillApiController::class, 'show'])->name('expenses.bills.show');
    Route::put('expenses/bills/{bill}', [PosExpenseBillApiController::class, 'update'])->name('expenses.bills.update');
    Route::post('expenses/bills/{bill}/pay', [PosExpenseBillApiController::class, 'pay'])->name('expenses.bills.pay');
    Route::delete('expenses/bills/{bill}', [PosExpenseBillApiController::class, 'destroy'])->name('expenses.bills.destroy');
    Route::get('expenses/bill-assignment-targets', [PosExpenseBillAssignmentApiController::class, 'index'])->name('expenses.bill-assignment-targets');
    Route::get('expenses/rentals', [\Modules\Pos\Http\Controllers\Api\PosExpenseRentalListApiController::class, 'index'])->name('expenses.rentals.index');
    Route::get('expenses/modifications', [PosExpenseModificationApiController::class, 'index'])->name('expenses.modifications.index');
    Route::post('expenses/modifications', [PosExpenseModificationApiController::class, 'store'])->name('expenses.modifications.store');
    Route::get('expenses/modifications/{modification}', [PosExpenseModificationApiController::class, 'show'])->name('expenses.modifications.show');
    Route::put('expenses/modifications/{modification}', [PosExpenseModificationApiController::class, 'update'])->name('expenses.modifications.update');
    Route::delete('expenses/modifications/{modification}', [PosExpenseModificationApiController::class, 'destroy'])->name('expenses.modifications.destroy');
    Route::get('expenses/investments', [PosExpenseInvestmentApiController::class, 'index'])->name('expenses.investments.index');
    Route::post('expenses/investments', [PosExpenseInvestmentApiController::class, 'store'])->name('expenses.investments.store');
    Route::get('expenses/investments/{investment}', [PosExpenseInvestmentApiController::class, 'show'])->name('expenses.investments.show');
    Route::post('expenses/investments/{investment}/contribute', [PosExpenseInvestmentApiController::class, 'contribute'])->name('expenses.investments.contribute');
    Route::delete('expenses/investments/{investment}', [PosExpenseInvestmentApiController::class, 'destroy'])->name('expenses.investments.destroy');

    Route::get('budgets', [PosBudgetApiController::class, 'index'])->name('budgets.index');
    Route::post('budgets', [PosBudgetApiController::class, 'store'])->name('budgets.store');
    Route::get('budgets/{budget}', [PosBudgetApiController::class, 'show'])->name('budgets.show');
    Route::put('budgets/{budget}', [PosBudgetApiController::class, 'updateDetails'])->name('budgets.update');
    Route::put('budgets/{budget}/items', [PosBudgetApiController::class, 'updateItems'])->name('budgets.items.update');
    Route::patch('budgets/{budget}/view-period', [PosBudgetApiController::class, 'updateViewPeriod'])->name('budgets.view-period.update');
    Route::post('budgets/{budget}/activate', [PosBudgetApiController::class, 'activate'])->name('budgets.activate');
    Route::post('budgets/{budget}/deactivate', [PosBudgetApiController::class, 'deactivate'])->name('budgets.deactivate');
    Route::get('budgets/{budget}/spending', [PosBudgetApiController::class, 'spending'])->name('budgets.spending');
    Route::get('budgets/{budget}/actuals', [PosBudgetApiController::class, 'listActuals'])->name('budgets.actuals.index');
    Route::post('budgets/{budget}/actuals', [PosBudgetApiController::class, 'storeActual'])->name('budgets.actuals.store');
    Route::delete('budgets/{budget}/actuals/{actual}', [PosBudgetApiController::class, 'destroyActual'])->name('budgets.actuals.destroy');
    Route::delete('budgets/{budget}', [PosBudgetApiController::class, 'destroy'])->name('budgets.destroy');
    Route::get('hr/employees', [\Modules\Pos\Http\Controllers\Api\PosHrEmployeeListApiController::class, 'index'])->name('hr.employees.index');
    Route::post('hr/employees', [\Modules\Pos\Http\Controllers\Api\PosHrEmployeeListApiController::class, 'store'])->name('hr.employees.store');
    Route::get('hr/employees/{employee}', [\Modules\Pos\Http\Controllers\Api\PosHrEmployeeListApiController::class, 'show'])->name('hr.employees.show');
    Route::patch('hr/employees/{employee}', [\Modules\Pos\Http\Controllers\Api\PosHrEmployeeListApiController::class, 'update'])->name('hr.employees.update');
    Route::get('hr/employees/{employee}/bills', [\Modules\Pos\Http\Controllers\Api\PosExpenseBillListApiController::class, 'forEmployee'])->name('hr.employees.bills');
    Route::get('hr/employees/{employee}/leave',[\Modules\Pos\Http\Controllers\Api\PosHrEmployeeLeaveApiController::class, 'show'])->name('hr.employees.leave');
    Route::get('hr/employees/{employee}/access', [\Modules\Pos\Http\Controllers\Api\PosHrEmployeeAccessApiController::class, 'show'])->name('hr.employees.access.show');
    Route::post('hr/employees/{employee}/access', [\Modules\Pos\Http\Controllers\Api\PosHrEmployeeAccessApiController::class, 'store'])->name('hr.employees.access.store');
    Route::post('hr/employees/{employee}/access/resend', [\Modules\Pos\Http\Controllers\Api\PosHrEmployeeAccessApiController::class, 'resend'])->middleware('throttle:10,1')->name('hr.employees.access.resend');
    Route::delete('hr/employees/{employee}/access', [\Modules\Pos\Http\Controllers\Api\PosHrEmployeeAccessApiController::class, 'destroy'])->name('hr.employees.access.destroy');
    Route::get('hr/departments', [\Modules\Pos\Http\Controllers\Api\PosHrDepartmentListApiController::class, 'index'])->name('hr.departments.index');
    Route::post('hr/departments', [\Modules\Pos\Http\Controllers\Api\PosHrDepartmentListApiController::class, 'store'])->name('hr.departments.store');
    Route::get('hr/departments/{department}', [\Modules\Pos\Http\Controllers\Api\PosHrDepartmentListApiController::class, 'show'])->name('hr.departments.show');
    Route::patch('hr/departments/{department}/salary-range', [\Modules\Pos\Http\Controllers\Api\PosHrDepartmentListApiController::class, 'updateSalaryRange'])->name('hr.departments.salary-range');
    Route::patch('hr/departments/{department}/leadership', [\Modules\Pos\Http\Controllers\Api\PosHrDepartmentListApiController::class, 'updateLeadership'])->name('hr.departments.leadership');
    Route::get('hr/departments/{department}/bills',[\Modules\Pos\Http\Controllers\Api\PosExpenseBillListApiController::class, 'forDepartment'])->name('hr.departments.bills');
    Route::delete('hr/departments/{department}',[\Modules\Pos\Http\Controllers\Api\PosHrDepartmentListApiController::class, 'destroy'])->name('hr.departments.destroy');
    Route::get('hr/job-titles', [\Modules\Pos\Http\Controllers\Api\PosHrJobTitleListApiController::class, 'index'])->name('hr.job-titles.index');
    Route::post('hr/job-titles', [\Modules\Pos\Http\Controllers\Api\PosHrJobTitleListApiController::class, 'store'])->name('hr.job-titles.store');
    Route::put('hr/job-titles/{jobTitle}', [\Modules\Pos\Http\Controllers\Api\PosHrJobTitleListApiController::class, 'update'])->name('hr.job-titles.update');
    Route::delete('hr/job-titles/{jobTitle}', [\Modules\Pos\Http\Controllers\Api\PosHrJobTitleListApiController::class, 'destroy'])->name('hr.job-titles.destroy');
    Route::get('hr/allowance-types', [\Modules\Pos\Http\Controllers\Api\PosHrAllowanceTypeApiController::class, 'index'])->name('hr.allowance-types.index');
    Route::post('hr/allowance-types', [\Modules\Pos\Http\Controllers\Api\PosHrAllowanceTypeApiController::class, 'store'])->name('hr.allowance-types.store');
    Route::delete('hr/allowance-types/{allowanceType}', [\Modules\Pos\Http\Controllers\Api\PosHrAllowanceTypeApiController::class, 'destroy'])->name('hr.allowance-types.destroy');
    Route::get('hr/leave-requests', [\Modules\Pos\Http\Controllers\Api\PosHrLeaveRequestApiController::class, 'index'])->name('hr.leave-requests.index');
    Route::post('hr/leave-requests/preview', [\Modules\Pos\Http\Controllers\Api\PosHrLeaveRequestApiController::class, 'preview'])->name('hr.leave-requests.preview');
    Route::post('hr/leave-requests', [\Modules\Pos\Http\Controllers\Api\PosHrLeaveRequestApiController::class, 'store'])->name('hr.leave-requests.store');
    Route::patch('hr/leave-requests/{leaveRequest}/status', [\Modules\Pos\Http\Controllers\Api\PosHrLeaveRequestApiController::class, 'updateStatus'])->name('hr.leave-requests.status');
    Route::delete('hr/leave-requests/{leaveRequest}', [\Modules\Pos\Http\Controllers\Api\PosHrLeaveRequestApiController::class, 'destroy'])->name('hr.leave-requests.destroy');
    Route::get('hr/leave-policies',[\Modules\Pos\Http\Controllers\Api\PosHrLeavePolicyApiController::class, 'index'])->name('hr.leave-policies.index');
    Route::post('hr/leave-policies', [\Modules\Pos\Http\Controllers\Api\PosHrLeavePolicyApiController::class, 'store'])->name('hr.leave-policies.store');
    Route::put('hr/leave-policies/{leavePolicy}', [\Modules\Pos\Http\Controllers\Api\PosHrLeavePolicyApiController::class, 'update'])->name('hr.leave-policies.update');
    Route::delete('hr/leave-policies/{leavePolicy}', [\Modules\Pos\Http\Controllers\Api\PosHrLeavePolicyApiController::class, 'destroy'])->name('hr.leave-policies.destroy');
    Route::get('hr/settings',[\Modules\Pos\Http\Controllers\Api\PosHrSettingsApiController::class, 'show'])->name('hr.settings.show');
    Route::put('hr/settings', [\Modules\Pos\Http\Controllers\Api\PosHrSettingsApiController::class, 'update'])->name('hr.settings.update');
    Route::get('hr/attendance', [\Modules\Pos\Http\Controllers\Api\PosHrAttendanceApiController::class, 'index'])->name('hr.attendance.index');
    Route::get('hr/attendance/gaps', [\Modules\Pos\Http\Controllers\Api\PosHrAttendanceApiController::class, 'gaps'])->name('hr.attendance.gaps');
    Route::post('hr/attendance/gaps/resolve', [\Modules\Pos\Http\Controllers\Api\PosHrAttendanceApiController::class, 'resolveGaps'])->name('hr.attendance.gaps.resolve');
    Route::post('hr/attendance/import',[\Modules\Pos\Http\Controllers\Api\PosHrAttendanceApiController::class, 'import'])->name('hr.attendance.import');

    Route::get('hr/payroll/rule-sets',                                     [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'index'])->name('hr.payroll.rule-sets.index');
    Route::post('hr/payroll/rule-sets',                                    [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'store'])->name('hr.payroll.rule-sets.store');
    Route::get('hr/payroll/rule-sets/{ruleSet}',                           [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'show'])->name('hr.payroll.rule-sets.show');
    Route::patch('hr/payroll/rule-sets/{ruleSet}',                         [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'update'])->name('hr.payroll.rule-sets.update');
    Route::delete('hr/payroll/rule-sets/{ruleSet}',                        [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'destroy'])->name('hr.payroll.rule-sets.destroy');
    Route::post('hr/payroll/rule-sets/{ruleSet}/rules',                    [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'storeRule'])->name('hr.payroll.rules.store');
    Route::patch('hr/payroll/rule-sets/{ruleSet}/rules/{rule}',            [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'updateRule'])->name('hr.payroll.rules.update');
    Route::delete('hr/payroll/rule-sets/{ruleSet}/rules/{rule}',           [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'destroyRule'])->name('hr.payroll.rules.destroy');
    Route::get('hr/payroll/templates',                                     [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'templateIndex'])->name('hr.payroll.templates.index');
    Route::post('hr/payroll/templates/{key}/install',                      [\Modules\Pos\Http\Controllers\Api\PosHrPayrollRuleSetApiController::class, 'templateInstall'])->name('hr.payroll.templates.install');
    Route::get('hr/payroll/cycles', [\Modules\Pos\Http\Controllers\Api\PosHrPayrollCycleApiController::class, 'index'])->name('hr.payroll.cycles.index');
    Route::post('hr/payroll/cycles', [\Modules\Pos\Http\Controllers\Api\PosHrPayrollCycleApiController::class, 'store'])->name('hr.payroll.cycles.store');
    Route::get('hr/payroll/cycles/{cycle}', [\Modules\Pos\Http\Controllers\Api\PosHrPayrollCycleApiController::class, 'show'])->name('hr.payroll.cycles.show');
    Route::delete('hr/payroll/cycles/{cycle}', [\Modules\Pos\Http\Controllers\Api\PosHrPayrollCycleApiController::class, 'destroy'])->name('hr.payroll.cycles.destroy');
    Route::post('hr/payroll/cycles/{cycle}/compute', [\Modules\Pos\Http\Controllers\Api\PosHrPayrollCycleApiController::class, 'compute'])->name('hr.payroll.cycles.compute');
    Route::post('hr/payroll/cycles/{cycle}/finalize', [\Modules\Pos\Http\Controllers\Api\PosHrPayrollCycleApiController::class, 'finalize'])->name('hr.payroll.cycles.finalize');
    Route::post('hr/payroll/cycles/{cycle}/payment', [\Modules\Pos\Http\Controllers\Api\PosHrPayrollCycleApiController::class, 'payment'])->name('hr.payroll.cycles.payment');
    Route::get('hr/payroll/cycles/{cycle}/salary-sheet', [\Modules\Pos\Http\Controllers\Api\PosHrPayrollCycleApiController::class, 'salarySheet'])->name('hr.payroll.cycles.salary-sheet');
    Route::post('hr/payroll/cycles/{cycle}/items/{item}/recompute', [\Modules\Pos\Http\Controllers\Api\PosHrPayrollItemApiController::class, 'recompute'])->name('hr.payroll.items.recompute');
    Route::get('rentals', [PosRentalApiController::class, 'index'])->name('rentals.index');
    Route::post('rentals', [PosRentalApiController::class, 'store'])->name('rentals.store');
    Route::get('rentals/{rental}', [PosRentalApiController::class, 'show'])->name('rentals.show');
    Route::put('rentals/{rental}', [PosRentalApiController::class, 'update'])->name('rentals.update');
    Route::post('rentals/{rental}/pay', [PosRentalApiController::class, 'pay'])->name('rentals.pay');
    Route::delete('rentals/{rental}', [PosRentalApiController::class, 'destroy'])->name('rentals.destroy');

    Route::get('finance/flow', [PosFinanceFlowApiController::class, 'index'])->name('finance.flow');
    Route::get('finance/overview', [PosFinanceFlowApiController::class, 'overview'])->name('finance.overview');

    // Notifications — kept reachable even while subscription-locked, so the
    // desktop app can still show the overdue-payment notification itself.
    Route::get('notifications', [PosNotificationApiController::class, 'index'])->name('notifications.index')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('notifications/read-all', [PosNotificationApiController::class, 'markAllRead'])->name('notifications.read-all')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::get('notifications/settings', [PosNotificationApiController::class, 'settingsShow'])->name('notifications.settings.show')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::put('notifications/settings', [PosNotificationApiController::class, 'settingsUpdate'])->name('notifications.settings.update')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('notifications/{id}/read', [PosNotificationApiController::class, 'markRead'])->name('notifications.read')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::post('notifications/{id}/unread', [PosNotificationApiController::class, 'markUnread'])->name('notifications.unread')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::delete('notifications/clear-all', [PosNotificationApiController::class, 'clearAll'])->name('notifications.clear-all')->withoutMiddleware(EnsureSubscriptionSettled::class);
    Route::delete('notifications/{id}', [PosNotificationApiController::class, 'destroy'])->whereNumber('id')->name('notifications.destroy')->withoutMiddleware(EnsureSubscriptionSettled::class);

    Route::get('properties', [PosPropertyApiController::class, 'index'])->name('properties.index');
    Route::post('properties', [PosPropertyApiController::class, 'store'])->name('properties.store');
    Route::delete('properties/{property}', [PosPropertyApiController::class, 'destroy'])->name('properties.destroy');

    Route::get('loans', [PosLoanApiController::class, 'index'])->name('loans.index');
    Route::post('loans', [PosLoanApiController::class, 'store'])->name('loans.store');
    Route::get('loans/{loan}', [PosLoanApiController::class, 'show'])->name('loans.show');
    Route::put('loans/{loan}', [PosLoanApiController::class, 'update'])->name('loans.update');
    Route::post('loans/{loan}/pay', [PosLoanApiController::class, 'pay'])->name('loans.pay');
    Route::delete('loans/{loan}', [PosLoanApiController::class, 'destroy'])->name('loans.destroy');
    Route::get('banks', [\Modules\Pos\Http\Controllers\Api\PosBankApiController::class, 'index'])->name('banks.index');
    Route::get('bank-types', [PosAccountApiController::class, 'bankTypes'])->name('bank-types.index');
    Route::get('accounts',  [PosAccountApiController::class, 'index'])->name('accounts.index');
    Route::post('accounts', [PosAccountApiController::class, 'store'])->name('accounts.store');

    Route::get('design-studio/designs',              [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'index'])->name('design-studio.designs.index');
    Route::post('design-studio/designs',             [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'store'])->name('design-studio.designs.store');
    Route::get('design-studio/designs/{design}',     [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'show'])->name('design-studio.designs.show');
    Route::patch('design-studio/designs/{design}',   [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'update'])->name('design-studio.designs.update');
    Route::delete('design-studio/designs/{design}',  [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'destroy'])->name('design-studio.designs.destroy');
    Route::get('design-studio/proposals',                         [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'proposals'])->name('design-studio.proposals.index');
    Route::post('design-studio/proposals',                        [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'storeProposal'])->name('design-studio.proposals.store');
    Route::post('design-studio/proposals/ai-content',             [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'aiProposalContent'])->name('design-studio.proposals.ai-content');
    Route::post('design-studio/proposals/{group}/ai-fill',        [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'aiProposalFill'])->name('design-studio.proposals.ai-fill');
    Route::post('design-studio/proposals/{group}/pages',          [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'addProposalPage'])->name('design-studio.proposals.add-page');
    Route::get('design-studio/proposals/{group}/pages',           [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'proposalPages'])->name('design-studio.proposals.pages');
    Route::delete('design-studio/proposals/{group}',              [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'destroyProposal'])->name('design-studio.proposals.destroy');
    Route::post('design-studio/proposals/{group}/link-invoice',   [\Modules\Pos\Http\Controllers\Api\PosDesignStudioApiController::class, 'linkProposalToInvoice'])->name('design-studio.proposals.link-invoice');
    Route::post('design-studio/ai-chat',                                  [\Modules\Pos\Http\Controllers\Api\DesignAiChatApiController::class, 'chat'])->name('design-studio.ai-chat');
    Route::post('design-studio/voice',                                    [\Modules\Pos\Http\Controllers\Api\DesignAiChatApiController::class, 'voice'])->name('design-studio.voice');
    Route::get ('design-studio/ai-image-job/{jobId}',                    [\Modules\Pos\Http\Controllers\Api\DesignAiChatApiController::class, 'imageJobStatus'])->name('design-studio.ai-image-job');

    Route::get  ('service/requests',                           [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'requests'])->name('service.requests.index');
    Route::post ('service/requests',                           [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'storeRequest'])->name('service.requests.store');
    Route::patch('service/requests/{serviceRequest}/status',   [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'updateRequestStatus'])->name('service.requests.status');
    Route::get ('service/catalog',                         [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'catalog'])->name('service.catalog.index');
    Route::post('service/catalog',                         [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'store'])->name('service.catalog.store');
    Route::get   ('service/catalog/{serviceItem}',          [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'show'])->name('service.catalog.show');
    Route::patch ('service/catalog/{serviceItem}',          [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'update'])->name('service.catalog.update');
    Route::delete('service/catalog/{serviceItem}',          [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'destroy'])->name('service.catalog.destroy');
    Route::put   ('service/catalog/{serviceItem}/employees',[\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'syncEmployees'])->name('service.catalog.employees.sync');
    Route::put   ('service/catalog/{serviceItem}/products', [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'syncProducts'])->name('service.catalog.products.sync');
    Route::get ('service/categories',                       [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'categories'])->name('service.categories.index');
    Route::post('service/categories',                       [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'storeCategory'])->name('service.categories.store');
    Route::put('service/categories/{serviceCategory}',      [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'updateCategory'])->name('service.categories.update');
    Route::delete('service/categories/{serviceCategory}',   [\Modules\Pos\Http\Controllers\Api\PosServiceApiController::class, 'destroyCategory'])->name('service.categories.destroy');

    Route::get('stock-audits', [PosStockAuditApiController::class, 'index'])->name('stock-audits.index');
    Route::post('stock-audits', [PosStockAuditApiController::class, 'store'])->name('stock-audits.store');
    Route::get('stock-audits/{stockAudit}', [PosStockAuditApiController::class, 'show'])->name('stock-audits.show');
    Route::put('stock-audits/{stockAudit}/lines', [PosStockAuditApiController::class, 'saveLines'])->name('stock-audits.save-lines');
    Route::post('stock-audits/{stockAudit}/finalize', [PosStockAuditApiController::class, 'finalize'])->name('stock-audits.finalize');
    Route::delete('stock-audits/{stockAudit}', [PosStockAuditApiController::class, 'destroy'])->name('stock-audits.destroy');

    Route::get('stock-transfers', [PosStockTransferApiController::class, 'index'])->name('stock-transfers.index');
    Route::post('stock-transfers', [PosStockTransferApiController::class, 'store'])->name('stock-transfers.store');
    Route::get('stock-transfers/{stockTransfer}', [PosStockTransferApiController::class, 'show'])->name('stock-transfers.show');
    Route::post('stock-transfers/{stockTransfer}/receive', [PosStockTransferApiController::class, 'receive'])->name('stock-transfers.receive');
    Route::post('stock-transfers/{stockTransfer}/cancel', [PosStockTransferApiController::class, 'cancel'])->name('stock-transfers.cancel');

    // User Management
    Route::get   ('me',             [PosUserManagementApiController::class, 'me'])     ->name('users.me');
    Route::get   ('users',          [PosUserManagementApiController::class, 'index'])  ->name('users.index');
    Route::post  ('users',          [PosUserManagementApiController::class, 'store'])  ->name('users.store');
    // Package user limit: seat usage/pricing, and buying extra users (Stripe Checkout)
    Route::get   ('users/seats',          [PosUserManagementApiController::class, 'seats'])       ->name('users.seats');
    Route::post  ('users/seats/checkout', [PosUserManagementApiController::class, 'purchaseSeats'])->middleware('throttle:10,1')->name('users.seats.checkout');
    Route::put   ('users/{member}', [PosUserManagementApiController::class, 'update']) ->name('users.update');
    Route::delete('users/{member}', [PosUserManagementApiController::class, 'destroy'])->name('users.destroy');
    Route::post  ('users/invitations/{invitation}/resend', [PosUserManagementApiController::class, 'resendInvitation'])->whereNumber('invitation')->middleware('throttle:10,1')->name('users.invitations.resend');
    Route::delete('users/invitations/{invitation}',        [PosUserManagementApiController::class, 'cancelInvitation'])->whereNumber('invitation')->name('users.invitations.cancel');

    // Role Management
    Route::get   ('roles',        [PosRoleManagementApiController::class, 'index'])  ->name('roles.index');
    Route::post  ('roles',        [PosRoleManagementApiController::class, 'store'])  ->name('roles.store');
    Route::put   ('roles/{role}', [PosRoleManagementApiController::class, 'update']) ->name('roles.update');
    Route::delete('roles/{role}', [PosRoleManagementApiController::class, 'destroy'])->name('roles.destroy');

    // Branch Management
    Route::get   ('branches',          [PosBranchManagementApiController::class, 'index'])  ->name('branches.index');
    Route::post  ('branches',          [PosBranchManagementApiController::class, 'store'])  ->name('branches.store');
    Route::put   ('branches/{branch}', [PosBranchManagementApiController::class, 'update']) ->name('branches.update');
    Route::delete('branches/{branch}', [PosBranchManagementApiController::class, 'destroy'])->name('branches.destroy');

    // Counters
    Route::post  ('verify-password',   [PosRegisterLockApiController::class, 'verifyPassword'])->name('verify-password');

    Route::get   ('counters',          [PosCounterApiController::class, 'index'])  ->name('counters.index');
    Route::post  ('counters',          [PosCounterApiController::class, 'store'])  ->name('counters.store');
    Route::patch ('counters/{counter}', [PosCounterApiController::class, 'update']) ->name('counters.update');
    Route::delete('counters/{counter}', [PosCounterApiController::class, 'destroy'])->name('counters.destroy');

    // Cashiers
    Route::get   ('cashiers',           [PosCashierApiController::class, 'index'])  ->name('cashiers.index');
    Route::post  ('cashiers',           [PosCashierApiController::class, 'store'])  ->name('cashiers.store');
    Route::patch ('cashiers/{cashier}', [PosCashierApiController::class, 'update']) ->name('cashiers.update');
    Route::delete('cashiers/{cashier}', [PosCashierApiController::class, 'destroy'])->name('cashiers.destroy');

    // Guide AI Chat
    Route::post('guide/chat',  [\Modules\Pos\Http\Controllers\Api\PosGuideChatApiController::class, 'chat'])->name('guide.chat');
    Route::post('guide/voice', [\Modules\Pos\Http\Controllers\Api\PosGuideChatApiController::class, 'voice'])->name('guide.voice');
    Route::get('guide/conversations', [\Modules\Pos\Http\Controllers\Api\PosGuideChatApiController::class, 'conversations'])->name('guide.conversations.index');
    Route::get('guide/conversations/{conversation}', [\Modules\Pos\Http\Controllers\Api\PosGuideChatApiController::class, 'conversationShow'])->whereNumber('conversation')->name('guide.conversations.show');
    Route::delete('guide/conversations/{conversation}', [\Modules\Pos\Http\Controllers\Api\PosGuideChatApiController::class, 'conversationDestroy'])->whereNumber('conversation')->name('guide.conversations.destroy');

    // CRM permissions (per-user function + stage access)
    Route::get   ('crm/permissions',                   [\Modules\Pos\Http\Controllers\Api\PosCrmPermissionApiController::class, 'index']) ->name('crm.permissions.index');
    Route::get   ('crm/permissions/me',                [\Modules\Pos\Http\Controllers\Api\PosCrmPermissionApiController::class, 'me'])    ->name('crm.permissions.me');
    Route::put   ('crm/permissions/users/{user}',      [\Modules\Pos\Http\Controllers\Api\PosCrmPermissionApiController::class, 'update'])->whereNumber('user')->name('crm.permissions.update');
    Route::delete('crm/permissions/users/{user}',      [\Modules\Pos\Http\Controllers\Api\PosCrmPermissionApiController::class, 'reset']) ->whereNumber('user')->name('crm.permissions.reset');
    Route::put   ('crm/permissions/roles/{role}',      [\Modules\Pos\Http\Controllers\Api\PosCrmPermissionApiController::class, 'updateRole'])->whereNumber('role')->name('crm.permissions.roles.update');
    Route::delete('crm/permissions/roles/{role}',      [\Modules\Pos\Http\Controllers\Api\PosCrmPermissionApiController::class, 'resetRole']) ->whereNumber('role')->name('crm.permissions.roles.reset');

    // CRM org structure (departments → members & heads, divisions, department pipelines, department settings)
    Route::get   ('crm/org',                                   [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'index'])          ->name('crm.org.index');
    Route::post  ('crm/org/departments/{department}/members',   [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'storeMember'])    ->whereNumber('department')->name('crm.org.members.store');
    Route::put   ('crm/org/members/{member}',                   [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'updateMember'])   ->whereNumber('member')->name('crm.org.members.update');
    Route::delete('crm/org/members/{member}',                   [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'destroyMember'])  ->whereNumber('member')->name('crm.org.members.destroy');
    Route::post  ('crm/org/departments/{department}/divisions', [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'storeDivision'])  ->whereNumber('department')->name('crm.org.divisions.store');
    Route::put   ('crm/org/divisions/{division}',               [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'updateDivision']) ->whereNumber('division')->name('crm.org.divisions.update');
    Route::delete('crm/org/divisions/{division}',               [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'destroyDivision'])->whereNumber('division')->name('crm.org.divisions.destroy');
    Route::put   ('crm/org/departments/{department}/settings',  [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'updateSettings']) ->whereNumber('department')->name('crm.org.settings.update');
    Route::post  ('crm/org/departments/{department}/pipeline',  [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'linkPipeline'])   ->whereNumber('department')->name('crm.org.pipeline.link');
    Route::delete('crm/org/departments/{department}/pipeline',  [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'unlinkPipeline']) ->whereNumber('department')->name('crm.org.pipeline.unlink');
    Route::delete('crm/org/departments/{department}/pipelines/{project}', [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'unlinkPipeline'])->whereNumber(['department', 'project'])->name('crm.org.pipeline.unlink-one');

    Route::get   ('crm/settings',                               [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'crmSettings'])    ->name('crm.settings.show');
    Route::put   ('crm/settings',                               [\Modules\Pos\Http\Controllers\Api\PosCrmOrgApiController::class, 'saveCrmSettings'])->name('crm.settings.update');

    // CRM ribbon notification counters (follow-ups due, approvals waiting, inbox, unsent inquiry reports)
    Route::get   ('crm/badge-counts',                  [\Modules\Pos\Http\Controllers\Api\PosCrmBadgeApiController::class, 'index'])  ->name('crm.badge-counts');

    // CRM marketing inbox (verify, forward, review flags, merge duplicates)
    Route::get   ('crm/inbox',                         [\Modules\Pos\Http\Controllers\Api\PosCrmInboxApiController::class, 'index'])  ->name('crm.inbox.index');
    Route::get   ('crm/inbox/leads/{lead}',            [\Modules\Pos\Http\Controllers\Api\PosCrmInboxApiController::class, 'show'])   ->whereNumber('lead')->name('crm.inbox.show');
    Route::put   ('crm/inbox/leads/{lead}',            [\Modules\Pos\Http\Controllers\Api\PosCrmInboxApiController::class, 'update']) ->whereNumber('lead')->name('crm.inbox.update');
    Route::post  ('crm/inbox/leads/{lead}/verify',     [\Modules\Pos\Http\Controllers\Api\PosCrmInboxApiController::class, 'verify']) ->whereNumber('lead')->name('crm.inbox.verify');
    Route::post  ('crm/inbox/leads/{lead}/review',     [\Modules\Pos\Http\Controllers\Api\PosCrmInboxApiController::class, 'review']) ->whereNumber('lead')->name('crm.inbox.review');
    Route::post  ('crm/inbox/leads/{lead}/forward',    [\Modules\Pos\Http\Controllers\Api\PosCrmInboxApiController::class, 'forward'])->whereNumber('lead')->name('crm.inbox.forward');
    Route::post  ('crm/inbox/leads/{lead}/merge',      [\Modules\Pos\Http\Controllers\Api\PosCrmInboxApiController::class, 'merge'])  ->whereNumber('lead')->name('crm.inbox.merge');

    // CRM lead bulk upload (CSV / XLSX: our template, Google Forms or Facebook Lead Ads exports)
    Route::get   ('crm/lead-imports',                  [\Modules\Pos\Http\Controllers\Api\PosCrmLeadImportApiController::class, 'index'])   ->name('crm.lead-imports.index');
    Route::get   ('crm/lead-imports/template',         [\Modules\Pos\Http\Controllers\Api\PosCrmLeadImportApiController::class, 'template'])->name('crm.lead-imports.template');
    Route::post  ('crm/lead-imports',                  [\Modules\Pos\Http\Controllers\Api\PosCrmLeadImportApiController::class, 'store'])   ->name('crm.lead-imports.store');
    Route::get   ('crm/lead-imports/{import}',         [\Modules\Pos\Http\Controllers\Api\PosCrmLeadImportApiController::class, 'show'])    ->whereNumber('import')->name('crm.lead-imports.show');
    Route::post  ('crm/lead-imports/{import}/departments', [\Modules\Pos\Http\Controllers\Api\PosCrmLeadImportApiController::class, 'departments'])->whereNumber('import')->name('crm.lead-imports.departments');
    Route::post  ('crm/lead-imports/{import}/preview',[\Modules\Pos\Http\Controllers\Api\PosCrmLeadImportApiController::class, 'preview']) ->whereNumber('import')->name('crm.lead-imports.preview');
    Route::post  ('crm/lead-imports/{import}/run',     [\Modules\Pos\Http\Controllers\Api\PosCrmLeadImportApiController::class, 'run'])     ->whereNumber('import')->name('crm.lead-imports.run');
    Route::get   ('crm/lead-imports/{import}/errors',  [\Modules\Pos\Http\Controllers\Api\PosCrmLeadImportApiController::class, 'errors'])  ->whereNumber('import')->name('crm.lead-imports.errors');
    Route::delete('crm/lead-imports/{import}',         [\Modules\Pos\Http\Controllers\Api\PosCrmLeadImportApiController::class, 'destroy']) ->whereNumber('import')->name('crm.lead-imports.destroy');

    // CRM lead workspace (assignees + history, unified timeline, internal messages, files, tasks) and the admin audit log
    Route::get   ('crm/leads/{lead}/workspace',                         [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'show'])              ->whereNumber('lead')->name('crm.leads.workspace');
    Route::get   ('crm/leads/{lead}/summary',                           [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'summary'])           ->whereNumber('lead')->name('crm.leads.summary');
    Route::post  ('crm/leads/{lead}/notifications/read',                [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'markNotificationsRead'])->whereNumber('lead')->name('crm.leads.notifications.read');
    Route::get   ('crm/leads/{lead}/assignees',                       [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'assignees'])         ->whereNumber('lead')->name('crm.leads.assignees.index');
    Route::put   ('crm/leads/{lead}/assignees',                         [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'syncAssignees'])     ->whereNumber('lead')->name('crm.leads.assignees.sync');
    Route::post  ('crm/leads/{lead}/assignees',                         [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'addAssignees'])      ->whereNumber('lead')->name('crm.leads.assignees.store');
    Route::delete('crm/leads/{lead}/assignees/{user}',                  [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'removeAssignee'])    ->whereNumber(['lead', 'user'])->name('crm.leads.assignees.destroy');
    Route::post  ('crm/leads/{lead}/assignees/{user}/primary',          [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'primaryAssignee'])   ->whereNumber(['lead', 'user'])->name('crm.leads.assignees.primary');
    Route::get   ('crm/leads/{lead}/timeline',                          [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'timeline'])          ->whereNumber('lead')->name('crm.leads.timeline');
    Route::get   ('crm/leads/{lead}/messages',                          [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'messages'])          ->whereNumber('lead')->name('crm.leads.messages.index');
    Route::post  ('crm/leads/{lead}/messages',                          [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'storeMessage'])      ->whereNumber('lead')->name('crm.leads.messages.store');
    Route::put   ('crm/leads/{lead}/messages/{message}',                [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'updateMessage'])     ->whereNumber(['lead', 'message'])->name('crm.leads.messages.update');
    Route::delete('crm/leads/{lead}/messages/{message}',                [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'destroyMessage'])    ->whereNumber(['lead', 'message'])->name('crm.leads.messages.destroy');
    Route::get   ('crm/leads/{lead}/attachments',                       [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'attachments'])       ->whereNumber('lead')->name('crm.leads.attachments.index');
    Route::post  ('crm/leads/{lead}/attachments',                       [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'storeAttachments'])  ->whereNumber('lead')->name('crm.leads.attachments.store');
    Route::get   ('crm/leads/{lead}/attachments/{attachment}/download', [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'downloadAttachment'])->whereNumber(['lead', 'attachment'])->name('crm.leads.attachments.download');
    Route::delete('crm/leads/{lead}/attachments/{attachment}',          [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'destroyAttachment']) ->whereNumber(['lead', 'attachment'])->name('crm.leads.attachments.destroy');
    Route::get   ('crm/leads/{lead}/tasks',                             [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'tasks'])             ->whereNumber('lead')->name('crm.leads.tasks.index');
    Route::post  ('crm/leads/{lead}/tasks',                             [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'storeTask'])         ->whereNumber('lead')->name('crm.leads.tasks.store');
    Route::get   ('crm/audit-logs',                                     [\Modules\Pos\Http\Controllers\Api\PosCrmLeadWorkspaceApiController::class, 'auditLogs'])         ->name('crm.audit-logs.index');

    // The signed-in user's CRM profile (name, designation, mobile) and signature — printed as
    // "Prepared by" / "Approved by" on quotations. Signatures sit in the file manager's admin-only "CRM / Signatures".
    Route::get   ('crm/profile',                                            [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'profile'])          ->name('crm.profile.show');
    Route::put   ('crm/profile',                                            [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'updateProfile'])    ->name('crm.profile.update');
    Route::post  ('crm/profile/signature',                                  [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'uploadSignature'])  ->name('crm.profile.signature.upload');
    Route::delete('crm/profile/signature',                                  [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'deleteSignature'])  ->name('crm.profile.signature.delete');
    // Admin only: every person's profile & signature (view and edit on their behalf)
    Route::get   ('crm/profiles',                                           [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'profiles'])           ->name('crm.profiles.index');
    Route::get   ('crm/profiles/{user}',                                    [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'userProfile'])        ->whereNumber('user')->name('crm.profiles.show');
    Route::put   ('crm/profiles/{user}',                                    [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'updateUserProfile'])  ->whereNumber('user')->name('crm.profiles.update');
    Route::post  ('crm/profiles/{user}/signature',                          [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'uploadUserSignature'])->whereNumber('user')->name('crm.profiles.signature.upload');
    Route::delete('crm/profiles/{user}/signature',                          [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'deleteUserSignature'])->whereNumber('user')->name('crm.profiles.signature.delete');

    // CRM lead quotations (built from inventory, stock-checked) and their approval → PDF → send to the customer
    Route::get   ('crm/leads/{lead}/quotations',                            [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'index'])           ->whereNumber('lead')->name('crm.leads.quotations.index');
    Route::post  ('crm/leads/{lead}/quotations',                            [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'store'])           ->whereNumber('lead')->name('crm.leads.quotations.store');
    Route::post  ('crm/leads/{lead}/quotations/stock-check',                [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'stockCheck'])      ->whereNumber('lead')->name('crm.leads.quotations.stock-check');
    Route::get   ('crm/leads/{lead}/quotations/customers',                  [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'customers'])       ->whereNumber('lead')->name('crm.leads.quotations.customers');
    Route::get   ('crm/leads/{lead}/quotations/catalog/brands',            [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'catalogBrands'])   ->whereNumber('lead')->name('crm.leads.quotations.catalog.brands');
    Route::get   ('crm/leads/{lead}/quotations/catalog/models',             [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'catalogModels'])   ->whereNumber('lead')->name('crm.leads.quotations.catalog.models');
    Route::get   ('crm/leads/{lead}/quotations/catalog/search',             [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'catalogSearch'])   ->whereNumber('lead')->name('crm.leads.quotations.catalog.search');
    Route::get   ('crm/leads/{lead}/quotations/catalog/products/{product}', [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'catalogProduct'])  ->whereNumber(['lead', 'product'])->name('crm.leads.quotations.catalog.product');
    Route::get   ('crm/leads/{lead}/quotations/{quotation}',                [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'show'])            ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.show');
    Route::put   ('crm/leads/{lead}/quotations/{quotation}',                [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'update'])          ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.update');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/revise',         [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'revise'])          ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.revise');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/responses',      [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'respond'])         ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.responses');
    Route::get   ('crm/leads/{lead}/quotations/{quotation}/versions',       [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'versions'])        ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.versions');
    Route::get   ('crm/leads/{lead}/quotations/{quotation}/diff',           [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'diff'])            ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.diff');
    Route::get   ('crm/customers/{customer}/quotations/{quotation}/versions', [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'customerVersions'])->whereNumber(['customer', 'quotation'])->name('crm.customers.quotations.versions');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/submit',        [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'submit'])          ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.submit');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/approve',        [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'approve'])         ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.approve');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/return',         [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'returnForChanges'])->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.return');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/reject',         [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'reject'])          ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.reject');
    Route::get   ('crm/leads/{lead}/quotations/{quotation}/pdf',            [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'pdf'])             ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.pdf');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/send',           [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'send'])            ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.send');
    Route::get   ('crm/quotation-approvals',                                [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'inbox'])           ->name('crm.quotation-approvals.index');
    // Revision control: an issued quotation changes only through a revision request the head approves
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/revision-requests',                   [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'requestRevision']) ->whereNumber(['lead', 'quotation'])->name('crm.leads.quotations.revision-requests.store');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/revision-requests/{revisionRequest}/approve', [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'approveRevision']) ->whereNumber(['lead', 'quotation', 'revisionRequest'])->name('crm.leads.quotations.revision-requests.approve');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/revision-requests/{revisionRequest}/reject',  [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'rejectRevision'])  ->whereNumber(['lead', 'quotation', 'revisionRequest'])->name('crm.leads.quotations.revision-requests.reject');
    Route::post  ('crm/leads/{lead}/quotations/{quotation}/revision-requests/{revisionRequest}/cancel',  [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'cancelRevision'])  ->whereNumber(['lead', 'quotation', 'revisionRequest'])->name('crm.leads.quotations.revision-requests.cancel');
    Route::get   ('crm/quotation-revision-requests',                        [\Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController::class, 'revisionInbox'])   ->name('crm.quotation-revision-requests.index');
    // Delivery terms — the quotation editor's Delivery dropdown, managed from the CRM ribbon
    Route::get   ('crm/delivery-terms',                [\Modules\Pos\Http\Controllers\Api\PosCrmDeliveryTermApiController::class, 'index'])  ->name('crm.delivery-terms.index');
    Route::post  ('crm/delivery-terms',                [\Modules\Pos\Http\Controllers\Api\PosCrmDeliveryTermApiController::class, 'store'])  ->name('crm.delivery-terms.store');
    Route::post  ('crm/delivery-terms/reorder',        [\Modules\Pos\Http\Controllers\Api\PosCrmDeliveryTermApiController::class, 'reorder'])->name('crm.delivery-terms.reorder');
    Route::put   ('crm/delivery-terms/{term}',         [\Modules\Pos\Http\Controllers\Api\PosCrmDeliveryTermApiController::class, 'update']) ->whereNumber('term')->name('crm.delivery-terms.update');
    Route::delete('crm/delivery-terms/{term}',         [\Modules\Pos\Http\Controllers\Api\PosCrmDeliveryTermApiController::class, 'destroy'])->whereNumber('term')->name('crm.delivery-terms.destroy');

    // CRM closing a lead: Won (+ invoice / sales order / project), Lost (lost reason), Reopen (head / admin)
    Route::get   ('crm/leads/{lead}/close-options', [\Modules\Pos\Http\Controllers\Api\PosCrmLeadCloseApiController::class, 'options'])->whereNumber('lead')->name('crm.leads.close-options');
    Route::post  ('crm/leads/{lead}/won',           [\Modules\Pos\Http\Controllers\Api\PosCrmLeadCloseApiController::class, 'won'])    ->whereNumber('lead')->name('crm.leads.won');
    Route::post  ('crm/leads/{lead}/lost',          [\Modules\Pos\Http\Controllers\Api\PosCrmLeadCloseApiController::class, 'lost'])   ->whereNumber('lead')->name('crm.leads.lost');
    Route::post  ('crm/leads/{lead}/reopen',        [\Modules\Pos\Http\Controllers\Api\PosCrmLeadCloseApiController::class, 'reopen']) ->whereNumber('lead')->name('crm.leads.reopen');

    // CRM follow-ups: my / team list, the lead's tab, log one; CRM email preference
    Route::get   ('crm/follow-ups',                    [\Modules\Pos\Http\Controllers\Api\PosCrmFollowUpApiController::class, 'index'])  ->name('crm.follow-ups.index');
    Route::post  ('crm/follow-ups/{followUp}/log',     [\Modules\Pos\Http\Controllers\Api\PosCrmFollowUpApiController::class, 'log'])    ->whereNumber('followUp')->name('crm.follow-ups.log');
    Route::post  ('crm/follow-ups/{followUp}/cancel',  [\Modules\Pos\Http\Controllers\Api\PosCrmFollowUpApiController::class, 'cancel']) ->whereNumber('followUp')->name('crm.follow-ups.cancel');
    Route::get   ('crm/leads/{lead}/follow-ups',       [\Modules\Pos\Http\Controllers\Api\PosCrmFollowUpApiController::class, 'forLead'])->whereNumber('lead')->name('crm.leads.follow-ups.index');
    Route::post  ('crm/leads/{lead}/follow-ups',       [\Modules\Pos\Http\Controllers\Api\PosCrmFollowUpApiController::class, 'store'])  ->whereNumber('lead')->name('crm.leads.follow-ups.store');
    Route::get   ('crm/notification-preferences',      [\Modules\Pos\Http\Controllers\Api\PosCrmFollowUpApiController::class, 'preferences'])      ->name('crm.notification-preferences.show');
    Route::put   ('crm/notification-preferences',      [\Modules\Pos\Http\Controllers\Api\PosCrmFollowUpApiController::class, 'updatePreferences'])->name('crm.notification-preferences.update');

    // CRM management dashboard (view only): admin, CEO, heads (own departments)
    Route::get   ('crm/reports/dashboard',       [\Modules\Pos\Http\Controllers\Api\PosCrmReportApiController::class, 'dashboard'])->name('crm.reports.dashboard');
    Route::get   ('crm/reports/dashboard/pdf',   [\Modules\Pos\Http\Controllers\Api\PosCrmReportApiController::class, 'pdf'])      ->name('crm.reports.dashboard.pdf');
    Route::get   ('crm/reports/dashboard/excel', [\Modules\Pos\Http\Controllers\Api\PosCrmReportApiController::class, 'excel'])    ->name('crm.reports.dashboard.excel');
    // CRM sales analysis report (ribbon → Report): grouped by department, customer, product… as JSON / PDF / CSV
    Route::get   ('crm/reports/sales-analysis',     [\Modules\Pos\Http\Controllers\Api\PosCrmReportApiController::class, 'salesAnalysis'])   ->name('crm.reports.sales-analysis');
    Route::get   ('crm/reports/sales-analysis/pdf', [\Modules\Pos\Http\Controllers\Api\PosCrmReportApiController::class, 'salesAnalysisPdf'])->name('crm.reports.sales-analysis.pdf');
    Route::get   ('crm/reports/sales-analysis/csv', [\Modules\Pos\Http\Controllers\Api\PosCrmReportApiController::class, 'salesAnalysisCsv'])->name('crm.reports.sales-analysis.csv');
    Route::get   ('crm/reports/sales-analysis/excel', [\Modules\Pos\Http\Controllers\Api\PosCrmReportApiController::class, 'salesAnalysisExcel'])->name('crm.reports.sales-analysis.excel');
    // CRM customer history (drill-down from a customer row of the report): inquiries, quotations, sales
    Route::get   ('crm/reports/customer-history',   [\Modules\Pos\Http\Controllers\Api\PosCrmReportApiController::class, 'customerHistory'])->name('crm.reports.customer-history');

    // CRM
    Route::get   ('crm/projects',                      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'projects'])    ->name('crm.projects.index');
    Route::post  ('crm/projects',                      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'createProject'])->name('crm.projects.store');
    Route::delete('crm/projects/{project}',            [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'deleteProject'])->name('crm.projects.destroy');
    Route::post  ('crm/projects/{project}/force-delete', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'forceDeleteProject'])->name('crm.projects.force-delete');
    Route::get   ('crm/projects/{project}/pipeline',   [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'pipeline'])    ->name('crm.projects.pipeline');
    Route::get   ('crm/projects/{project}/custom-data-leads', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'customDataLeads'])->name('crm.projects.custom-data-leads');
    Route::get   ('crm/projects/{project}/contacts',   [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'projectContacts'])->name('crm.projects.contacts');
    Route::get   ('crm/projects/{project}/stages',     [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'stages'])       ->name('crm.projects.stages.index');
    Route::post  ('crm/projects/{project}/stages',     [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'createStage'])  ->name('crm.projects.stages.store');
    Route::post  ('crm/projects/{project}/stages/reorder', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'reorderStages'])->name('crm.projects.stages.reorder');
    Route::post  ('crm/projects/{project}/stages/bulk-delete', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'bulkDeleteStages'])->name('crm.projects.stages.bulk-delete');
    Route::post  ('crm/projects/{project}/stages/restore-standard', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'restoreStandardStages'])->name('crm.projects.stages.restore-standard');
    Route::put   ('crm/projects/{project}/stages/{stage}', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'updateStage'])  ->name('crm.projects.stages.update');
    Route::delete('crm/projects/{project}/stages/{stage}', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'deleteStage'])  ->name('crm.projects.stages.destroy');
    Route::put   ('crm/projects/{project}/stages/{stage}/behaviours', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'updateStageBehaviours'])->name('crm.projects.stages.behaviours');
    Route::get   ('crm/projects/{project}/stages/{stage}/mail-template',      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'stageMailTemplate'])      ->name('crm.projects.stages.mail-template.show');
    Route::put   ('crm/projects/{project}/stages/{stage}/mail-template',      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'saveStageMailTemplate'])  ->name('crm.projects.stages.mail-template.save');
    Route::delete('crm/projects/{project}/stages/{stage}/mail-template',      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'deleteStageMailTemplate'])->name('crm.projects.stages.mail-template.destroy');
    Route::post  ('crm/projects/{project}/stages/{stage}/mail-template/send', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'sendStageMail'])          ->name('crm.projects.stages.mail-template.send');
    Route::post  ('crm/projects/{project}/leads',      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'createLead'])  ->name('crm.leads.store');
    Route::put   ('crm/leads/{lead}',                  [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'updateLead'])  ->name('crm.leads.update');
    Route::post  ('crm/leads/{lead}/move-stage',       [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'moveLead'])    ->name('crm.leads.move-stage');
    Route::post  ('crm/leads/{lead}/hold',             [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'holdLead'])    ->name('crm.leads.hold');
    Route::post  ('crm/leads/{lead}/resume',           [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'resumeLead'])  ->name('crm.leads.resume');
    Route::post  ('crm/leads/{lead}/convert',          [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'convertLead']) ->name('crm.leads.convert');
    Route::get   ('crm/statuses',                      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'statuses'])    ->name('crm.statuses.index');
    Route::post  ('crm/leads/{lead}/checklist', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'setLeadChecklistItem'])->name('crm.leads.checklist');
    Route::post  ('crm/leads/{lead}/stage-requests/{moveRequest}/approve', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'approveStageMove'])->name('crm.leads.stage-requests.approve');
    Route::post  ('crm/leads/{lead}/stage-requests/{moveRequest}/reject',  [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'rejectStageMove']) ->name('crm.leads.stage-requests.reject');
    Route::get   ('crm/custom-statuses',              [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'customStatuses'])     ->name('crm.custom-statuses.index');
    Route::post  ('crm/custom-statuses',               [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'createCustomStatus']) ->name('crm.custom-statuses.store');
    Route::put   ('crm/custom-statuses/{status}',      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'updateCustomStatus']) ->name('crm.custom-statuses.update');
    Route::delete('crm/custom-statuses/{status}',      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'deleteCustomStatus']) ->name('crm.custom-statuses.destroy');
    Route::get   ('crm/lost-reasons',                 [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'lostReasons']) ->name('crm.lost-reasons.index');
    Route::get   ('crm/lead-sources',                  [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'leadSources']) ->name('crm.lead-sources.index');
    Route::delete('crm/leads/{lead}',                  [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'deleteLead'])  ->name('crm.leads.destroy');
    Route::get   ('crm/leads/{lead}/history',          [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'leadHistory']) ->name('crm.leads.history');
    Route::get   ('crm/projects/{project}/history',    [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'projectHistory'])->name('crm.projects.history');
    Route::get   ('crm/projects/{project}/history/flow', [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'projectHistoryFlow'])->name('crm.projects.history.flow');
    // CRM daily inquiry management: status pop-up, allocation record, limit exceptions, daily reports
    Route::get   ('crm/inquiries/status',                     [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'status'])         ->name('crm.inquiries.status');
    Route::get   ('crm/inquiries/allocations',                [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'allocations'])    ->name('crm.inquiries.allocations');
    Route::get   ('crm/inquiries/exceptions',                 [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'exceptions'])     ->name('crm.inquiries.exceptions.index');
    Route::post  ('crm/inquiries/exceptions',                 [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'grantException']) ->name('crm.inquiries.exceptions.store');
    Route::delete('crm/inquiries/exceptions/{exception}',     [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'revokeException'])->whereNumber('exception')->name('crm.inquiries.exceptions.destroy');
    Route::get   ('crm/inquiries/reports',                    [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'reports'])        ->name('crm.inquiries.reports.index');
    Route::post  ('crm/inquiries/reports/generate',           [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'generate'])       ->name('crm.inquiries.reports.generate');
    Route::get   ('crm/inquiries/reports/{report}',           [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'report'])         ->whereNumber('report')->name('crm.inquiries.reports.show');
    Route::post  ('crm/inquiries/reports/{report}/review',    [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'review'])         ->whereNumber('report')->name('crm.inquiries.reports.review');
    Route::post  ('crm/inquiries/reports/{report}/send',      [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'send'])           ->whereNumber('report')->name('crm.inquiries.reports.send');
    Route::get   ('crm/leads/{lead}/inquiry-capacity',        [\Modules\Pos\Http\Controllers\Api\PosCrmInquiryApiController::class, 'leadCapacity'])   ->whereNumber('lead')->name('crm.leads.inquiry-capacity');

    Route::get   ('crm/overview',                      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'overview'])    ->name('crm.overview');
    Route::get   ('crm/contacts',                      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'contacts'])    ->name('crm.contacts.index');
    Route::get   ('crm/customers/{customer}',          [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'customer'])    ->whereNumber('customer')->name('crm.customers.show');
    Route::get   ('crm/tasks',                         [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'tasksList'])   ->name('crm.tasks.index');
    Route::post  ('crm/tasks',                         [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'createTask'])  ->name('crm.tasks.store');
    Route::post  ('crm/tasks/{task}/complete',         [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'completeTask'])->name('crm.tasks.complete');
    Route::post  ('crm/tasks/{task}/reopen',           [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'reopenTask'])  ->name('crm.tasks.reopen');
    Route::delete('crm/tasks/{task}',                  [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'deleteTask'])  ->name('crm.tasks.destroy');
    // CRM Forms
    Route::get   ('crm/projects/{project}/forms',                      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'forms'])          ->name('crm.forms.index');
    Route::post  ('crm/projects/{project}/forms',                      [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'createForm'])      ->name('crm.forms.store');
    Route::post  ('crm/projects/{project}/forms/manual-entry',         [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'manualEntryForm']) ->name('crm.forms.manual-entry');
    Route::get   ('crm/projects/{project}/forms/{form}',               [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'getForm'])         ->name('crm.forms.show');
    Route::put   ('crm/projects/{project}/forms/{form}',               [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'updateForm'])      ->name('crm.forms.update');
    Route::post  ('crm/projects/{project}/forms/{form}/default',       [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'setDefaultForm'])  ->name('crm.forms.set-default');
    Route::post  ('crm/projects/{project}/forms/{form}/submit-lead',   [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'submitFormLead']) ->name('crm.forms.submit-lead');
    Route::post  ('crm/projects/{project}/forms/{form}/publish',       [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'publishForm'])     ->name('crm.forms.publish');
    Route::post  ('crm/projects/{project}/forms/{form}/unpublish',     [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'unpublishForm'])   ->name('crm.forms.unpublish');
    Route::delete('crm/projects/{project}/forms/{form}',               [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'deleteForm'])      ->name('crm.forms.destroy');
    Route::get   ('crm/form-templates',                                [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'formTemplates'])   ->name('crm.form-templates.index');
    // CRM Website & API window: pipelines/forms with field keys, endpoints, and CRM API keys (admins)
    Route::get   ('crm/website-api',                 [\Modules\Pos\Http\Controllers\Api\PosCrmWebsiteApiController::class, 'index'])     ->name('crm.website-api.index');
    Route::get   ('crm/website-api/keys',            [\Modules\Pos\Http\Controllers\Api\PosCrmWebsiteApiController::class, 'keys'])      ->name('crm.website-api.keys.index');
    Route::post  ('crm/website-api/keys',            [\Modules\Pos\Http\Controllers\Api\PosCrmWebsiteApiController::class, 'storeKey'])  ->name('crm.website-api.keys.store');
    Route::patch ('crm/website-api/keys/{key}/toggle', [\Modules\Pos\Http\Controllers\Api\PosCrmWebsiteApiController::class, 'toggleKey']) ->whereNumber('key')->name('crm.website-api.keys.toggle');
    Route::delete('crm/website-api/keys/{key}',      [\Modules\Pos\Http\Controllers\Api\PosCrmWebsiteApiController::class, 'destroyKey'])->whereNumber('key')->name('crm.website-api.keys.destroy');
    // CRM Custom Fields
    Route::get   ('crm/projects/{project}/custom-fields',              [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'customFieldsList'])->name('crm.custom-fields.index');
    Route::post  ('crm/projects/{project}/custom-fields',              [\Modules\Pos\Http\Controllers\Api\PosCrmApiController::class, 'createCustomField'])->name('crm.custom-fields.store');

    // Mail
    Route::post  ('mail/sync',                        [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'syncMailbox'])    ->name('mail.sync');
    Route::post  ('mail/test',                        [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'testMail'])        ->name('mail.test');
    Route::post  ('mail/verify-credentials',          [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'verifyCredentials'])->name('mail.verify-credentials');
    Route::get   ('mail/threads',                     [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'threads'])        ->name('mail.threads.index');
    Route::get   ('mail/thread',                      [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'thread'])         ->name('mail.thread.show');
    Route::get   ('mail/messages',                    [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'messages'])       ->name('mail.messages.index');
    Route::get   ('mail/messages/{message}',          [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'show'])           ->name('mail.messages.show');
    Route::post  ('mail/messages/{message}/read',     [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'markRead'])       ->name('mail.messages.read');
    Route::post  ('mail/send',                        [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'send'])           ->name('mail.send');
    Route::post  ('mail/preview',                     [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'preview'])        ->name('mail.preview');
    Route::get   ('mail/recipients',                 [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'recipients'])     ->name('mail.recipients.index');
    Route::get   ('mail/templates',                   [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'templates'])      ->name('mail.templates.index');
    Route::post  ('mail/templates',                   [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'createTemplate']) ->name('mail.templates.store');
    Route::get   ('mail/template-presets',            [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'templatePresets'])->name('mail.templates.presets');
    Route::put   ('mail/templates/{template}',        [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'updateTemplate']) ->name('mail.templates.update');
    Route::delete('mail/templates/{template}',        [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'deleteTemplate']) ->name('mail.templates.destroy');
    Route::get   ('mail/scheduled',                   [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'scheduled'])      ->name('mail.scheduled.index');
    Route::delete('mail/scheduled/{scheduledMail}',   [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'cancelScheduled'])->name('mail.scheduled.destroy');
    Route::get   ('mail/filters',                     [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'filters'])        ->name('mail.filters.index');
    Route::post  ('mail/filters',                     [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'createFilter'])   ->name('mail.filters.store');
    Route::post  ('mail/filters/reorder',             [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'reorderFilters']) ->name('mail.filters.reorder');
    Route::put   ('mail/filters/{filter}',            [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'updateFilter'])   ->name('mail.filters.update');
    Route::delete('mail/filters/{filter}',            [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'deleteFilter'])   ->name('mail.filters.destroy');
    Route::get   ('mail/settings',                    [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'settingsGet'])     ->name('mail.settings.show');
    Route::patch ('mail/settings',                    [\Modules\Pos\Http\Controllers\Api\PosMailApiController::class, 'settingsUpdate'])  ->name('mail.settings.update');

    // Developers
    Route::get   ('developers/keys',                           [\Modules\Developers\Http\Controllers\Api\DeveloperApiKeyApiController::class,  'index'])->name('developers.keys.index');
    Route::post  ('developers/keys',                           [\Modules\Developers\Http\Controllers\Api\DeveloperApiKeyApiController::class,  'store'])->name('developers.keys.store');
    Route::patch ('developers/keys/{id}/toggle',               [\Modules\Developers\Http\Controllers\Api\DeveloperApiKeyApiController::class,  'toggle'])->where('id', '[0-9]+')->name('developers.keys.toggle');
    Route::delete('developers/keys/{id}',                      [\Modules\Developers\Http\Controllers\Api\DeveloperApiKeyApiController::class,  'destroy'])->where('id', '[0-9]+')->name('developers.keys.destroy');
    Route::get   ('developers/webhooks',                       [\Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController::class, 'index'])->name('developers.webhooks.index');
    Route::post  ('developers/webhooks',                       [\Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController::class, 'store'])->name('developers.webhooks.store');
    Route::patch ('developers/webhooks/{id}',                  [\Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController::class, 'update'])->where('id', '[0-9]+')->name('developers.webhooks.update');
    Route::post  ('developers/webhooks/{id}/regenerate-secret',[\Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController::class, 'regenerateSecret'])->where('id', '[0-9]+')->name('developers.webhooks.regenerate-secret');
    Route::post  ('developers/webhooks/{id}/test',             [\Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController::class, 'test'])->where('id', '[0-9]+')->name('developers.webhooks.test');
    Route::get   ('developers/webhooks/{id}/deliveries',                     [\Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController::class, 'deliveries'])->where('id', '[0-9]+')->name('developers.webhooks.deliveries');
    Route::get   ('developers/webhooks/{id}/deliveries/{delivery}',          [\Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController::class, 'delivery'])->where(['id' => '[0-9]+', 'delivery' => '[0-9]+'])->name('developers.webhooks.deliveries.show');
    Route::post  ('developers/webhooks/{id}/deliveries/{delivery}/redeliver',[\Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController::class, 'redeliver'])->where(['id' => '[0-9]+', 'delivery' => '[0-9]+'])->name('developers.webhooks.deliveries.redeliver');
    Route::delete('developers/webhooks/{id}',                  [\Modules\Developers\Http\Controllers\Api\DeveloperWebhookApiController::class, 'destroy'])->where('id', '[0-9]+')->name('developers.webhooks.destroy');

    // Advertising Agency — Brand Management + Event Management
    // ── Brands ──────────────────────────────────────────────────────────────
    Route::get   ('brand-mgmt/brands',              [\Modules\AdvertisingAgency\Http\Controllers\Api\BrandApiController::class,    'index'])   ->name('brand-mgmt.brands.index');
    Route::post  ('brand-mgmt/brands',              [\Modules\AdvertisingAgency\Http\Controllers\Api\BrandApiController::class,    'store'])   ->name('brand-mgmt.brands.store');
    Route::post  ('brand-mgmt/brands/import',       [\Modules\AdvertisingAgency\Http\Controllers\Api\BrandApiController::class,    'import'])  ->name('brand-mgmt.brands.import');
    Route::put   ('brand-mgmt/brands/{brand}',      [\Modules\AdvertisingAgency\Http\Controllers\Api\BrandApiController::class,    'update'])  ->name('brand-mgmt.brands.update');
    Route::delete('brand-mgmt/brands/{brand}',      [\Modules\AdvertisingAgency\Http\Controllers\Api\BrandApiController::class,    'destroy']) ->name('brand-mgmt.brands.destroy');
    // ── Reporters ────────────────────────────────────────────────────────────
    Route::get   ('brand-mgmt/reporters',           [\Modules\AdvertisingAgency\Http\Controllers\Api\ReporterApiController::class, 'index'])   ->name('brand-mgmt.reporters.index');
    Route::post  ('brand-mgmt/reporters',           [\Modules\AdvertisingAgency\Http\Controllers\Api\ReporterApiController::class, 'store'])   ->name('brand-mgmt.reporters.store');
    Route::put   ('brand-mgmt/reporters/{reporter}',[\Modules\AdvertisingAgency\Http\Controllers\Api\ReporterApiController::class, 'update'])  ->name('brand-mgmt.reporters.update');
    Route::delete('brand-mgmt/reporters/{reporter}',[\Modules\AdvertisingAgency\Http\Controllers\Api\ReporterApiController::class, 'destroy']) ->name('brand-mgmt.reporters.destroy');
    // ── Officers ─────────────────────────────────────────────────────────────
    Route::get   ('brand-mgmt/officers',            [\Modules\AdvertisingAgency\Http\Controllers\Api\OfficerApiController::class,  'index'])   ->name('brand-mgmt.officers.index');
    Route::post  ('brand-mgmt/officers',            [\Modules\AdvertisingAgency\Http\Controllers\Api\OfficerApiController::class,  'store'])   ->name('brand-mgmt.officers.store');
    Route::put   ('brand-mgmt/officers/{officer}',  [\Modules\AdvertisingAgency\Http\Controllers\Api\OfficerApiController::class,  'update'])  ->name('brand-mgmt.officers.update');
    Route::delete('brand-mgmt/officers/{officer}',  [\Modules\AdvertisingAgency\Http\Controllers\Api\OfficerApiController::class,  'destroy']) ->name('brand-mgmt.officers.destroy');
    // ── Jobs ─────────────────────────────────────────────────────────────────
    Route::get   ('brand-mgmt/jobs',                [\Modules\AdvertisingAgency\Http\Controllers\Api\JobApiController::class,      'index'])   ->name('brand-mgmt.jobs.index');
    Route::post  ('brand-mgmt/jobs',                [\Modules\AdvertisingAgency\Http\Controllers\Api\JobApiController::class,      'store'])   ->name('brand-mgmt.jobs.store');
    Route::post  ('brand-mgmt/jobs/import',         [\Modules\AdvertisingAgency\Http\Controllers\Api\JobApiController::class,      'import'])  ->name('brand-mgmt.jobs.import');
    Route::put   ('brand-mgmt/jobs/{job}',          [\Modules\AdvertisingAgency\Http\Controllers\Api\JobApiController::class,      'update'])  ->name('brand-mgmt.jobs.update');
    Route::delete('brand-mgmt/jobs/{job}',          [\Modules\AdvertisingAgency\Http\Controllers\Api\JobApiController::class,      'destroy']) ->name('brand-mgmt.jobs.destroy');
    // ── Agencies ─────────────────────────────────────────────────────────────
    Route::get   ('brand-mgmt/agencies',            [\Modules\AdvertisingAgency\Http\Controllers\Api\AgencyApiController::class,   'index'])   ->name('brand-mgmt.agencies.index');
    Route::post  ('brand-mgmt/agencies',            [\Modules\AdvertisingAgency\Http\Controllers\Api\AgencyApiController::class,   'store'])   ->name('brand-mgmt.agencies.store');
    Route::put   ('brand-mgmt/agencies/{agency}',   [\Modules\AdvertisingAgency\Http\Controllers\Api\AgencyApiController::class,   'update'])  ->name('brand-mgmt.agencies.update');
    Route::delete('brand-mgmt/agencies/{agency}',   [\Modules\AdvertisingAgency\Http\Controllers\Api\AgencyApiController::class,   'destroy']) ->name('brand-mgmt.agencies.destroy');
    // ── Salary Sheets ─────────────────────────────────────────────────────────
    Route::get   ('brand-mgmt/salary-sheets/next-ref',       [\Modules\AdvertisingAgency\Http\Controllers\Api\SalarySheetApiController::class, 'nextRef'])  ->name('brand-mgmt.salary-sheets.next-ref');
    Route::get   ('brand-mgmt/salary-sheets',                [\Modules\AdvertisingAgency\Http\Controllers\Api\SalarySheetApiController::class, 'index'])    ->name('brand-mgmt.salary-sheets.index');
    Route::post  ('brand-mgmt/salary-sheets',                [\Modules\AdvertisingAgency\Http\Controllers\Api\SalarySheetApiController::class, 'store'])    ->name('brand-mgmt.salary-sheets.store');
    Route::get   ('brand-mgmt/salary-sheets/{id}',           [\Modules\AdvertisingAgency\Http\Controllers\Api\SalarySheetApiController::class, 'show'])     ->name('brand-mgmt.salary-sheets.show');
    Route::put   ('brand-mgmt/salary-sheets/{id}',           [\Modules\AdvertisingAgency\Http\Controllers\Api\SalarySheetApiController::class, 'update'])   ->name('brand-mgmt.salary-sheets.update');
    Route::delete('brand-mgmt/salary-sheets/{id}',           [\Modules\AdvertisingAgency\Http\Controllers\Api\SalarySheetApiController::class, 'destroy'])  ->name('brand-mgmt.salary-sheets.destroy');
    Route::post  ('brand-mgmt/salary-sheets/{id}/save-rows', [\Modules\AdvertisingAgency\Http\Controllers\Api\SalarySheetApiController::class, 'saveRows']) ->name('brand-mgmt.salary-sheets.save-rows');
    // ── Coordinators ─────────────────────────────────────────────────────────
    Route::get   ('brand-mgmt/coordinators',               [\Modules\AdvertisingAgency\Http\Controllers\Api\CoordinatorApiController::class, 'index'])   ->name('brand-mgmt.coordinators.index');
    Route::post  ('brand-mgmt/coordinators',               [\Modules\AdvertisingAgency\Http\Controllers\Api\CoordinatorApiController::class, 'store'])   ->name('brand-mgmt.coordinators.store');
    Route::put   ('brand-mgmt/coordinators/{coordinator}', [\Modules\AdvertisingAgency\Http\Controllers\Api\CoordinatorApiController::class, 'update'])  ->name('brand-mgmt.coordinators.update');
    Route::delete('brand-mgmt/coordinators/{coordinator}', [\Modules\AdvertisingAgency\Http\Controllers\Api\CoordinatorApiController::class, 'destroy']) ->name('brand-mgmt.coordinators.destroy');
    // ── Promoters ─────────────────────────────────────────────────────────────
    Route::get   ('brand-mgmt/promoters',              [\Modules\AdvertisingAgency\Http\Controllers\Api\PromoterApiController::class, 'index'])   ->name('brand-mgmt.promoters.index');
    Route::post  ('brand-mgmt/promoters',              [\Modules\AdvertisingAgency\Http\Controllers\Api\PromoterApiController::class, 'store'])   ->name('brand-mgmt.promoters.store');
    Route::put   ('brand-mgmt/promoters/{promoter}',   [\Modules\AdvertisingAgency\Http\Controllers\Api\PromoterApiController::class, 'update'])  ->name('brand-mgmt.promoters.update');
    Route::delete('brand-mgmt/promoters/{promoter}',   [\Modules\AdvertisingAgency\Http\Controllers\Api\PromoterApiController::class, 'destroy']) ->name('brand-mgmt.promoters.destroy');
    // ── Promoter Positions ────────────────────────────────────────────────────
    Route::get   ('brand-mgmt/promoter-positions',       [\Modules\AdvertisingAgency\Http\Controllers\Api\PromoterPositionApiController::class, 'index'])   ->name('brand-mgmt.promoter-positions.index');
    Route::post  ('brand-mgmt/promoter-positions',       [\Modules\AdvertisingAgency\Http\Controllers\Api\PromoterPositionApiController::class, 'store'])   ->name('brand-mgmt.promoter-positions.store');
    Route::put   ('brand-mgmt/promoter-positions/{id}',  [\Modules\AdvertisingAgency\Http\Controllers\Api\PromoterPositionApiController::class, 'update'])  ->name('brand-mgmt.promoter-positions.update');
    Route::delete('brand-mgmt/promoter-positions/{id}',  [\Modules\AdvertisingAgency\Http\Controllers\Api\PromoterPositionApiController::class, 'destroy']) ->name('brand-mgmt.promoter-positions.destroy');
});
