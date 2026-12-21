<?php

use Illuminate\Support\Facades\Route;
use Modules\Restaurant\Http\Controllers\Api\IngredientApiController;
use Modules\Restaurant\Http\Controllers\Api\IngredientPurchaseApiController;
use Modules\Restaurant\Http\Controllers\Api\KitchenDisplayApiController;
use Modules\Restaurant\Http\Controllers\Api\MenuApiController;
use Modules\Restaurant\Http\Controllers\Api\MenuCategoryApiController;
use Modules\Restaurant\Http\Controllers\Api\MenuDesignApiController;
use Modules\Restaurant\Http\Controllers\Api\MenuItemApiController;
use Modules\Restaurant\Http\Controllers\Api\OrderApiController;
use Modules\Restaurant\Http\Controllers\Api\ReservationApiController;
use Modules\Restaurant\Http\Controllers\Api\RestaurantReportApiController;
use Modules\Restaurant\Http\Controllers\Api\RestaurantSettingsApiController;
use Modules\Restaurant\Http\Controllers\Api\TableApiController;
use Modules\Restaurant\Services\RestaurantReportService;
use Modules\Pos\Http\Middleware\PosIdempotency;

// PosIdempotency: writes the desktop app queued offline (Idempotency-Key header) run once.
Route::middleware(['api', 'auth:sanctum', PosIdempotency::class])->prefix('restaurant')->group(function (): void {

    // Orders — literal routes BEFORE wildcard
    Route::get('/orders/bootstrap',                              [OrderApiController::class, 'bootstrap'])      ->name('api.restaurant.orders.bootstrap');
    Route::get('/orders/item-statuses',                          [OrderApiController::class, 'itemStatuses'])   ->name('api.restaurant.orders.item-statuses');
    Route::get('/orders',                                        [OrderApiController::class, 'index'])          ->name('api.restaurant.orders.index');
    Route::post('/orders',                                       [OrderApiController::class, 'store'])          ->name('api.restaurant.orders.store');
    Route::post('/orders/pay-part',                              [OrderApiController::class, 'payPart'])        ->name('api.restaurant.orders.pay-part');
    Route::get('/orders/{order}',                                [OrderApiController::class, 'show'])           ->name('api.restaurant.orders.show');
    Route::patch('/orders/{order}/status',                       [OrderApiController::class, 'transition'])     ->name('api.restaurant.orders.transition');
    Route::patch('/orders/{order}/delivery',                     [OrderApiController::class, 'updateDelivery']) ->name('api.restaurant.orders.delivery');
    Route::patch('/orders/{order}/charges',                      [OrderApiController::class, 'updateCharges'])  ->name('api.restaurant.orders.charges');

    // Billing settings: service charge per order type, which tax rules apply
    Route::get('/settings', [RestaurantSettingsApiController::class, 'show'])  ->name('api.restaurant.settings.show');
    Route::put('/settings', [RestaurantSettingsApiController::class, 'update'])->name('api.restaurant.settings.update');

    // Kitchen Display (KDS) settings: look, tickets, order types, timer colours, refresh
    Route::put('/reports/food-cost-target', [RestaurantReportApiController::class, 'saveTarget'])->name('api.restaurant.reports.target');
    Route::get('/reports/{report}',     [RestaurantReportApiController::class, 'show'])->whereIn('report', RestaurantReportService::REPORTS)->name('api.restaurant.reports.show');
    Route::get('/reports/{report}/pdf', [RestaurantReportApiController::class, 'pdf'])->whereIn('report', RestaurantReportService::REPORTS)->name('api.restaurant.reports.pdf');
    Route::get('/reports/{report}/csv', [RestaurantReportApiController::class, 'csv'])->whereIn('report', RestaurantReportService::REPORTS)->name('api.restaurant.reports.csv');
    Route::get('/kitchen-display', [KitchenDisplayApiController::class, 'show'])  ->name('api.restaurant.kitchen-display.show');
    Route::put('/kitchen-display', [KitchenDisplayApiController::class, 'update'])->name('api.restaurant.kitchen-display.update');

    Route::post('/orders/{order}/items',                         [OrderApiController::class, 'addItems'])       ->name('api.restaurant.orders.add-items');
    Route::patch('/orders/{order}/items/{item}/status',          [OrderApiController::class, 'updateItemStatus'])->name('api.restaurant.orders.item-status');
    Route::delete('/orders/{order}/items/{item}',                [OrderApiController::class, 'deleteItem'])     ->name('api.restaurant.orders.delete-item');
    Route::post('/orders/{order}/complete',                      [OrderApiController::class, 'completeOrder'])  ->name('api.restaurant.orders.complete');
    Route::delete('/orders/{order}',                             [OrderApiController::class, 'clearOrder'])     ->name('api.restaurant.orders.clear');

    // Menus: Breakfast, Lunch, Delivery (literals before {menu} wildcard)
    Route::get('/menus',                   [MenuApiController::class, 'index'])    ->name('api.restaurant.menus.index');
    Route::get('/menus/choices',           [MenuApiController::class, 'choices'])  ->name('api.restaurant.menus.choices');
    Route::post('/menus',                  [MenuApiController::class, 'store'])    ->name('api.restaurant.menus.store');
    Route::post('/menus/reorder',          [MenuApiController::class, 'reorder'])  ->name('api.restaurant.menus.reorder');
    Route::put('/menus/{menu}',            [MenuApiController::class, 'update'])   ->name('api.restaurant.menus.update');
    Route::patch('/menus/{menu}/active',   [MenuApiController::class, 'setActive'])->name('api.restaurant.menus.active');
    Route::post('/menus/{menu}/duplicate', [MenuApiController::class, 'duplicate'])->name('api.restaurant.menus.duplicate');
    Route::delete('/menus/{menu}',         [MenuApiController::class, 'destroy'])  ->name('api.restaurant.menus.destroy');

    // Menu Designer: look, web address and QR code of the public menu pages
    Route::get('/menu-designer',          [MenuDesignApiController::class, 'show'])   ->name('api.restaurant.menu-designer.show');
    Route::put('/menu-designer',          [MenuDesignApiController::class, 'update']) ->name('api.restaurant.menu-designer.update');
    Route::post('/menu-designer/preview', [MenuDesignApiController::class, 'preview'])->name('api.restaurant.menu-designer.preview');

    // Menu Items (toggle before {menuItem} wildcard)
    Route::get('/menu-items',                              [MenuItemApiController::class, 'index'])             ->name('api.restaurant.menu-items.index');
    Route::post('/menu-items',                             [MenuItemApiController::class, 'store'])             ->name('api.restaurant.menu-items.store');
    Route::get('/menu-items/{menuItem}',                   [MenuItemApiController::class, 'show'])              ->name('api.restaurant.menu-items.show');
    Route::put('/menu-items/{menuItem}',                   [MenuItemApiController::class, 'update'])            ->name('api.restaurant.menu-items.update');
    Route::delete('/menu-items/{menuItem}',                [MenuItemApiController::class, 'destroy'])           ->name('api.restaurant.menu-items.destroy');
    Route::patch('/menu-items/{menuItem}/toggle',          [MenuItemApiController::class, 'toggleAvailability'])->name('api.restaurant.menu-items.toggle');
    Route::get('/menu-items/{menuItem}/ingredients',       [MenuItemApiController::class, 'getIngredients'])    ->name('api.restaurant.menu-items.ingredients.index');
    Route::put('/menu-items/{menuItem}/ingredients',       [MenuItemApiController::class, 'syncIngredients'])   ->name('api.restaurant.menu-items.ingredients.sync');
    Route::get('/menu-items/{menuItem}/options',           [MenuItemApiController::class, 'getOptions'])        ->name('api.restaurant.menu-items.options.index');
    Route::put('/menu-items/{menuItem}/options',           [MenuItemApiController::class, 'syncOptions'])       ->name('api.restaurant.menu-items.options.sync');

    // Menu Categories (reorder before {menuCategory} wildcard)
    Route::post('/menu-categories/reorder',          [MenuCategoryApiController::class, 'reorder']) ->name('api.restaurant.menu-cats.reorder');
    Route::get('/menu-categories',                   [MenuCategoryApiController::class, 'index'])   ->name('api.restaurant.menu-cats.index');
    Route::post('/menu-categories',                  [MenuCategoryApiController::class, 'store'])   ->name('api.restaurant.menu-cats.store');
    Route::put('/menu-categories/{menuCategory}',    [MenuCategoryApiController::class, 'update'])  ->name('api.restaurant.menu-cats.update');
    Route::delete('/menu-categories/{menuCategory}', [MenuCategoryApiController::class, 'destroy']) ->name('api.restaurant.menu-cats.destroy');

    // Tables (positions before {table} wildcard)
    Route::post('/tables/positions',        [TableApiController::class, 'savePositions'])->name('api.restaurant.tables.positions');
    Route::get('/tables',                   [TableApiController::class, 'index'])        ->name('api.restaurant.tables.index');
    Route::post('/tables',                  [TableApiController::class, 'store'])        ->name('api.restaurant.tables.store');
    Route::put('/tables/{restaurantTable}', [TableApiController::class, 'update'])       ->name('api.restaurant.tables.update');
    Route::delete('/tables/{restaurantTable}', [TableApiController::class, 'destroy'])   ->name('api.restaurant.tables.destroy');

    // Reservations (table bookings)
    Route::get('/reservations',                        [ReservationApiController::class, 'index'])       ->name('api.restaurant.reservations.index');
    Route::post('/reservations',                       [ReservationApiController::class, 'store'])       ->name('api.restaurant.reservations.store');
    Route::put('/reservations/{reservation}',          [ReservationApiController::class, 'update'])      ->name('api.restaurant.reservations.update');
    Route::patch('/reservations/{reservation}/status', [ReservationApiController::class, 'updateStatus'])->name('api.restaurant.reservations.status');
    Route::delete('/reservations/{reservation}',       [ReservationApiController::class, 'destroy'])     ->name('api.restaurant.reservations.destroy');

    // Ingredient Purchase Orders — literals before {po} wildcard
    Route::get('/purchase-orders',                                [IngredientPurchaseApiController::class, 'index'])      ->name('api.restaurant.purchase-orders.index');
    Route::post('/purchase-orders',                               [IngredientPurchaseApiController::class, 'store'])      ->name('api.restaurant.purchase-orders.store');
    Route::get('/purchase-orders/{ingredientPurchaseOrder}',      [IngredientPurchaseApiController::class, 'show'])       ->name('api.restaurant.purchase-orders.show');
    Route::put('/purchase-orders/{ingredientPurchaseOrder}',      [IngredientPurchaseApiController::class, 'update'])     ->name('api.restaurant.purchase-orders.update');
    Route::post('/purchase-orders/{ingredientPurchaseOrder}/place-order', [IngredientPurchaseApiController::class, 'placeOrder']) ->name('api.restaurant.purchase-orders.place-order');
    Route::post('/purchase-orders/{ingredientPurchaseOrder}/cancel',      [IngredientPurchaseApiController::class, 'cancel'])     ->name('api.restaurant.purchase-orders.cancel');
    Route::delete('/purchase-orders/{ingredientPurchaseOrder}',   [IngredientPurchaseApiController::class, 'destroy'])    ->name('api.restaurant.purchase-orders.destroy');
    Route::post('/purchase-orders/{ingredientPurchaseOrder}/grn', [IngredientPurchaseApiController::class, 'createGrn'])  ->name('api.restaurant.purchase-orders.grn');

    // Ingredients
    Route::get('/ingredients',                          [IngredientApiController::class, 'index'])        ->name('api.restaurant.ingredients.index');
    Route::post('/ingredients',                         [IngredientApiController::class, 'store'])        ->name('api.restaurant.ingredients.store');
    Route::put('/ingredients/{ingredient}',             [IngredientApiController::class, 'update'])       ->name('api.restaurant.ingredients.update');
    Route::delete('/ingredients/{ingredient}',          [IngredientApiController::class, 'destroy'])      ->name('api.restaurant.ingredients.destroy');
    Route::post('/ingredients/{ingredient}/stock-in',   [IngredientApiController::class, 'stockIn'])      ->name('api.restaurant.ingredients.stock-in');
    Route::get('/ingredients/{ingredient}/transactions', [IngredientApiController::class, 'transactions'])->name('api.restaurant.ingredients.transactions');

});
