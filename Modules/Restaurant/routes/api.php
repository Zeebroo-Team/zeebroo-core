<?php

use Illuminate\Support\Facades\Route;
use Modules\Restaurant\Http\Controllers\Api\DeliveryServiceApiController;
use Modules\Restaurant\Http\Controllers\Api\IngredientApiController;
use Modules\Restaurant\Http\Controllers\Api\IngredientPurchaseApiController;
use Modules\Restaurant\Http\Controllers\Api\KitchenDisplayApiController;
use Modules\Restaurant\Http\Controllers\Api\MenuApiController;
use Modules\Restaurant\Http\Controllers\Api\MenuCategoryApiController;
use Modules\Restaurant\Http\Controllers\Api\MenuDesignApiController;
use Modules\Restaurant\Http\Controllers\Api\MenuItemApiController;
use Modules\Restaurant\Http\Controllers\Api\OrderApiController;
use Modules\Restaurant\Http\Controllers\Api\OutsourceApiController;
use Modules\Restaurant\Http\Controllers\Api\ReservationApiController;
use Modules\Restaurant\Http\Controllers\Api\RestaurantReportApiController;
use Modules\Restaurant\Http\Controllers\Api\RestaurantSettingsApiController;
use Modules\Restaurant\Http\Controllers\Api\RoomChargeApiController;
use Modules\Restaurant\Http\Controllers\Api\SoldOutApiController;
use Modules\Restaurant\Http\Controllers\Api\StockCountApiController;
use Modules\Restaurant\Http\Controllers\Api\TableApiController;
use Modules\Restaurant\Http\Controllers\Api\WasteApiController;
use Modules\Restaurant\Http\Middleware\RequireRestaurantPermission;
use Modules\Restaurant\Services\RestaurantReportService;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\PosIdempotency;

// Staff need one of these permissions (owners, admins and cashier logins always pass).
// The reports check their own (rst_reports) in the controller.
$need    = fn (string ...$keys): string => RequireRestaurantPermission::class . ':' . implode(',', $keys);
$any     = $need('rst_pos', 'rst_orders', 'rst_floor', 'rst_menu', 'rst_ingredients', 'rst_kitchen'); // lists most screens load
$see     = $need('rst_pos', 'rst_orders', 'rst_kitchen');  // see orders, change kitchen status (cancel: checked in the controller)
$take    = $need('rst_pos', 'rst_orders');                 // take and change orders
$pos     = $need('rst_pos');                               // take payment
$orders  = $need('rst_orders');                            // cancel orders, remove sent items
$floor   = $need('rst_floor');
$seat    = $need('rst_floor', 'rst_pos');                  // seat booked guests
$menu    = $need('rst_menu');
$recipe  = $need('rst_menu', 'rst_ingredients');
$soldOut = $need('rst_pos', 'rst_kitchen', 'rst_menu');    // mark a dish sold out
$stock   = $need('rst_ingredients');
$buy     = $need('rst_ingredients', 'inv_purchasing');     // receive outsourced dishes
$kitchen = $need('rst_kitchen');
$discount = $need('rst_discount');                         // give a bill discount

// PosIdempotency: writes the desktop app queued offline (Idempotency-Key header) run once.
Route::middleware(['api', 'auth:sanctum', PosIdempotency::class])->prefix('restaurant')->group(function () use ($need, $any, $see, $take, $pos, $orders, $floor, $seat, $menu, $recipe, $soldOut, $stock, $buy, $kitchen, $discount): void {

    // Orders — literal routes BEFORE wildcard
    Route::get('/orders/bootstrap',                              [OrderApiController::class, 'bootstrap'])      ->middleware($any)->name('api.restaurant.orders.bootstrap');
    Route::get('/orders/item-statuses',                          [OrderApiController::class, 'itemStatuses'])   ->middleware($see)->name('api.restaurant.orders.item-statuses');
    Route::get('/orders',                                        [OrderApiController::class, 'index'])          ->middleware($see)->name('api.restaurant.orders.index');
    Route::post('/orders',                                       [OrderApiController::class, 'store'])          ->middleware($take)->name('api.restaurant.orders.store');
    Route::post('/orders/pay-part',                              [OrderApiController::class, 'payPart'])        ->middleware($pos)->name('api.restaurant.orders.pay-part');
    // Charge a bill to a hotel room: only for a package with Hotel Management
    $hotel = EnsureFeatureInPlan::class . ':hotel_management';
    Route::get('/rooms',                                         [RoomChargeApiController::class, 'rooms'])     ->middleware([$pos, $hotel])->name('api.restaurant.rooms');
    Route::post('/orders/charge-to-room',                        [RoomChargeApiController::class, 'charge'])    ->middleware([$pos, $hotel])->name('api.restaurant.orders.charge-to-room');
    Route::post('/orders/discount',                              [OrderApiController::class, 'discount'])       ->middleware($discount)->name('api.restaurant.orders.discount');
    Route::get('/orders/{order}',                                [OrderApiController::class, 'show'])           ->middleware($see)->name('api.restaurant.orders.show');
    Route::patch('/orders/{order}/status',                       [OrderApiController::class, 'transition'])     ->middleware($see)->name('api.restaurant.orders.transition');
    Route::patch('/orders/{order}/station-status',               [OrderApiController::class, 'stationStatus'])  ->middleware($see)->name('api.restaurant.orders.station-status');
    Route::patch('/orders/{order}/delivery',                     [OrderApiController::class, 'updateDelivery']) ->middleware($take)->name('api.restaurant.orders.delivery');
    Route::patch('/orders/{order}/charges',                      [OrderApiController::class, 'updateCharges'])  ->middleware($take)->name('api.restaurant.orders.charges');

    // Billing settings: service charge per order type, which tax rules apply
    Route::get('/settings', [RestaurantSettingsApiController::class, 'show'])  ->middleware($any)->name('api.restaurant.settings.show');
    Route::put('/settings', [RestaurantSettingsApiController::class, 'update'])->middleware($take)->name('api.restaurant.settings.update');

    // Delivery services: Own Delivery, Uber Eats, PickMe Food and the business's own
    Route::get('/delivery-services', [DeliveryServiceApiController::class, 'index']) ->middleware($any)->name('api.restaurant.delivery-services.index');
    Route::put('/delivery-services', [DeliveryServiceApiController::class, 'update'])->middleware($take)->name('api.restaurant.delivery-services.update');

    // Kitchen Display (KDS) settings: look, tickets, order types, timer colours, refresh
    Route::put('/reports/food-cost-target', [RestaurantReportApiController::class, 'saveTarget'])->name('api.restaurant.reports.target');
    Route::get('/reports/{report}',     [RestaurantReportApiController::class, 'show'])->whereIn('report', RestaurantReportService::REPORTS)->name('api.restaurant.reports.show');
    Route::get('/reports/{report}/pdf', [RestaurantReportApiController::class, 'pdf'])->whereIn('report', RestaurantReportService::REPORTS)->name('api.restaurant.reports.pdf');
    Route::get('/reports/{report}/csv', [RestaurantReportApiController::class, 'csv'])->whereIn('report', RestaurantReportService::REPORTS)->name('api.restaurant.reports.csv');
    Route::get('/kitchen-display', [KitchenDisplayApiController::class, 'show'])  ->middleware($any)->name('api.restaurant.kitchen-display.show');
    Route::put('/kitchen-display', [KitchenDisplayApiController::class, 'update'])->middleware($kitchen)->name('api.restaurant.kitchen-display.update');

    Route::post('/orders/{order}/items',                         [OrderApiController::class, 'addItems'])       ->middleware($take)->name('api.restaurant.orders.add-items');
    Route::patch('/orders/{order}/items/{item}/status',          [OrderApiController::class, 'updateItemStatus'])->middleware($see)->name('api.restaurant.orders.item-status');
    Route::post('/orders/{order}/items/{item}/remove',           [OrderApiController::class, 'removeItem'])     ->middleware($orders)->name('api.restaurant.orders.remove-item');
    Route::post('/orders/{order}/complete',                      [OrderApiController::class, 'completeOrder'])  ->middleware($pos)->name('api.restaurant.orders.complete');
    Route::delete('/orders/{order}',                             [OrderApiController::class, 'clearOrder'])     ->middleware($orders)->name('api.restaurant.orders.clear');

    // Menus: Breakfast, Lunch, Delivery (literals before {menu} wildcard)
    Route::get('/menus',                   [MenuApiController::class, 'index'])    ->middleware($any)->name('api.restaurant.menus.index');
    Route::get('/menus/choices',           [MenuApiController::class, 'choices'])  ->middleware($menu)->name('api.restaurant.menus.choices');
    Route::post('/menus',                  [MenuApiController::class, 'store'])    ->middleware($menu)->name('api.restaurant.menus.store');
    Route::post('/menus/reorder',          [MenuApiController::class, 'reorder'])  ->middleware($menu)->name('api.restaurant.menus.reorder');
    Route::put('/menus/{menu}',            [MenuApiController::class, 'update'])   ->middleware($menu)->name('api.restaurant.menus.update');
    Route::patch('/menus/{menu}/active',   [MenuApiController::class, 'setActive'])->middleware($menu)->name('api.restaurant.menus.active');
    Route::post('/menus/{menu}/duplicate', [MenuApiController::class, 'duplicate'])->middleware($menu)->name('api.restaurant.menus.duplicate');
    Route::delete('/menus/{menu}',         [MenuApiController::class, 'destroy'])  ->middleware($menu)->name('api.restaurant.menus.destroy');

    // Menu Designer: look, web address and QR code of the public menu pages
    Route::get('/menu-designer',          [MenuDesignApiController::class, 'show'])   ->middleware($menu)->name('api.restaurant.menu-designer.show');
    Route::put('/menu-designer',          [MenuDesignApiController::class, 'update']) ->middleware($menu)->name('api.restaurant.menu-designer.update');
    Route::post('/menu-designer/preview', [MenuDesignApiController::class, 'preview'])->middleware($menu)->name('api.restaurant.menu-designer.preview');

    // Sold out: dishes that ran out for now (POS and kitchen screens)
    Route::get('/sold-out',            [SoldOutApiController::class, 'index']) ->middleware($any)->name('api.restaurant.sold-out.index');
    Route::get('/sold-out/dishes',     [SoldOutApiController::class, 'dishes'])->middleware($soldOut)->name('api.restaurant.sold-out.dishes');
    Route::put('/sold-out/{menuItem}', [SoldOutApiController::class, 'update'])->middleware($soldOut)->name('api.restaurant.sold-out.update');

    // Menu Items (toggle before {menuItem} wildcard)
    Route::get('/menu-items',                              [MenuItemApiController::class, 'index'])             ->middleware($any)->name('api.restaurant.menu-items.index');
    Route::post('/menu-items',                             [MenuItemApiController::class, 'store'])             ->middleware($menu)->name('api.restaurant.menu-items.store');
    Route::get('/menu-items/combo-dishes',                 [MenuItemApiController::class, 'comboDishes'])       ->middleware($menu)->name('api.restaurant.menu-items.combo-dishes');
    Route::get('/menu-items/{menuItem}',                   [MenuItemApiController::class, 'show'])              ->middleware($any)->name('api.restaurant.menu-items.show');
    Route::put('/menu-items/{menuItem}',                   [MenuItemApiController::class, 'update'])            ->middleware($menu)->name('api.restaurant.menu-items.update');
    Route::delete('/menu-items/{menuItem}',                [MenuItemApiController::class, 'destroy'])           ->middleware($menu)->name('api.restaurant.menu-items.destroy');
    Route::patch('/menu-items/{menuItem}/toggle',          [MenuItemApiController::class, 'toggleAvailability'])->middleware($menu)->name('api.restaurant.menu-items.toggle');
    Route::get('/menu-items/{menuItem}/ingredients',       [MenuItemApiController::class, 'getIngredients'])    ->middleware($recipe)->name('api.restaurant.menu-items.ingredients.index');
    Route::put('/menu-items/{menuItem}/ingredients',       [MenuItemApiController::class, 'syncIngredients'])   ->middleware($menu)->name('api.restaurant.menu-items.ingredients.sync');
    Route::get('/menu-items/{menuItem}/options',           [MenuItemApiController::class, 'getOptions'])        ->middleware($recipe)->name('api.restaurant.menu-items.options.index');
    Route::get('/menu-items/{menuItem}/combo',             [MenuItemApiController::class, 'getCombo'])          ->middleware($any)->name('api.restaurant.menu-items.combo.index');
    Route::put('/menu-items/{menuItem}/combo',             [MenuItemApiController::class, 'syncCombo'])         ->middleware($menu)->name('api.restaurant.menu-items.combo.sync');
    Route::put('/menu-items/{menuItem}/options',           [MenuItemApiController::class, 'syncOptions'])       ->middleware($menu)->name('api.restaurant.menu-items.options.sync');

    // Menu Categories (reorder before {menuCategory} wildcard)
    Route::post('/menu-categories/reorder',          [MenuCategoryApiController::class, 'reorder']) ->middleware($menu)->name('api.restaurant.menu-cats.reorder');
    Route::get('/menu-categories',                   [MenuCategoryApiController::class, 'index'])   ->middleware($any)->name('api.restaurant.menu-cats.index');
    Route::post('/menu-categories',                  [MenuCategoryApiController::class, 'store'])   ->middleware($menu)->name('api.restaurant.menu-cats.store');
    Route::put('/menu-categories/{menuCategory}',    [MenuCategoryApiController::class, 'update'])  ->middleware($menu)->name('api.restaurant.menu-cats.update');
    Route::delete('/menu-categories/{menuCategory}', [MenuCategoryApiController::class, 'destroy']) ->middleware($menu)->name('api.restaurant.menu-cats.destroy');

    // Tables (positions before {table} wildcard)
    Route::post('/tables/positions',        [TableApiController::class, 'savePositions'])->middleware($floor)->name('api.restaurant.tables.positions');
    Route::get('/tables',                   [TableApiController::class, 'index'])        ->middleware($any)->name('api.restaurant.tables.index');
    Route::post('/tables',                  [TableApiController::class, 'store'])        ->middleware($floor)->name('api.restaurant.tables.store');
    Route::post('/tables/{restaurantTable}/move', [OrderApiController::class, 'moveTable'])->middleware($take)->name('api.restaurant.tables.move');
    Route::put('/tables/{restaurantTable}', [TableApiController::class, 'update'])       ->middleware($floor)->name('api.restaurant.tables.update');
    Route::delete('/tables/{restaurantTable}', [TableApiController::class, 'destroy'])   ->middleware($floor)->name('api.restaurant.tables.destroy');

    // Reservations (table bookings). POS staff may seat guests or mark a no-show: checked in the controller.
    Route::get('/reservations/board',                  [ReservationApiController::class, 'board'])       ->middleware($any)->name('api.restaurant.reservations.board');
    Route::get('/reservations',                        [ReservationApiController::class, 'index'])       ->middleware($floor)->name('api.restaurant.reservations.index');
    Route::post('/reservations',                       [ReservationApiController::class, 'store'])       ->middleware($floor)->name('api.restaurant.reservations.store');
    Route::put('/reservations/{reservation}',          [ReservationApiController::class, 'update'])      ->middleware($floor)->name('api.restaurant.reservations.update');
    Route::patch('/reservations/{reservation}/status', [ReservationApiController::class, 'updateStatus'])->middleware($seat)->name('api.restaurant.reservations.status');
    Route::delete('/reservations/{reservation}',       [ReservationApiController::class, 'destroy'])     ->middleware($floor)->name('api.restaurant.reservations.destroy');

    // Ingredient Purchase Orders — literals before {po} wildcard
    Route::get('/purchase-orders',                                [IngredientPurchaseApiController::class, 'index'])      ->middleware($stock)->name('api.restaurant.purchase-orders.index');
    Route::post('/purchase-orders',                               [IngredientPurchaseApiController::class, 'store'])      ->middleware($stock)->name('api.restaurant.purchase-orders.store');
    Route::get('/purchase-orders/{ingredientPurchaseOrder}',      [IngredientPurchaseApiController::class, 'show'])       ->middleware($stock)->name('api.restaurant.purchase-orders.show');
    Route::put('/purchase-orders/{ingredientPurchaseOrder}',      [IngredientPurchaseApiController::class, 'update'])     ->middleware($stock)->name('api.restaurant.purchase-orders.update');
    Route::post('/purchase-orders/{ingredientPurchaseOrder}/place-order', [IngredientPurchaseApiController::class, 'placeOrder']) ->middleware($stock)->name('api.restaurant.purchase-orders.place-order');
    Route::post('/purchase-orders/{ingredientPurchaseOrder}/cancel',      [IngredientPurchaseApiController::class, 'cancel'])     ->middleware($stock)->name('api.restaurant.purchase-orders.cancel');
    Route::delete('/purchase-orders/{ingredientPurchaseOrder}',   [IngredientPurchaseApiController::class, 'destroy'])    ->middleware($stock)->name('api.restaurant.purchase-orders.destroy');
    Route::post('/purchase-orders/{ingredientPurchaseOrder}/grn', [IngredientPurchaseApiController::class, 'createGrn'])  ->middleware($stock)->name('api.restaurant.purchase-orders.grn');

    // Ingredients
    Route::get('/ingredients',                          [IngredientApiController::class, 'index'])        ->middleware($recipe)->name('api.restaurant.ingredients.index');
    Route::post('/ingredients',                         [IngredientApiController::class, 'store'])        ->middleware($stock)->name('api.restaurant.ingredients.store');
    Route::put('/ingredients/{ingredient}',             [IngredientApiController::class, 'update'])       ->middleware($stock)->name('api.restaurant.ingredients.update');
    Route::delete('/ingredients/{ingredient}',          [IngredientApiController::class, 'destroy'])      ->middleware($stock)->name('api.restaurant.ingredients.destroy');
    Route::post('/ingredients/{ingredient}/stock-in',   [IngredientApiController::class, 'stockIn'])      ->middleware($stock)->name('api.restaurant.ingredients.stock-in');
    Route::post('/ingredients/{ingredient}/waste',      [IngredientApiController::class, 'waste'])        ->middleware($stock)->name('api.restaurant.ingredients.waste');
    Route::post('/stock-counts',                        [StockCountApiController::class, 'store'])        ->middleware($stock)->name('api.restaurant.stock-counts.store');
    Route::put('/ingredients/{ingredient}/expiry',      [IngredientApiController::class, 'saveExpiry'])   ->middleware($stock)->name('api.restaurant.ingredients.expiry');
    Route::post('/ingredients/{ingredient}/expiry/{batch}/waste', [IngredientApiController::class, 'wasteExpired'])->middleware($stock)->name('api.restaurant.ingredients.expiry.waste');
    Route::get('/ingredients/{ingredient}/transactions', [IngredientApiController::class, 'transactions'])->middleware($stock)->name('api.restaurant.ingredients.transactions');

    // Outsourced dishes (bought ready made): stock, GRNs, returns to the supplier, waste
    Route::get('/outsource/items',                   [OutsourceApiController::class, 'items'])     ->middleware($need('rst_ingredients', 'inv_purchasing', 'rst_menu'))->name('api.restaurant.outsource.items');
    Route::post('/outsource/items/{menuItem}/waste', [OutsourceApiController::class, 'waste'])     ->middleware($stock)->name('api.restaurant.outsource.waste');
    Route::get('/outsource/grns',                    [OutsourceApiController::class, 'grns'])      ->middleware($buy)->name('api.restaurant.outsource.grns');
    Route::post('/outsource/grns',                   [OutsourceApiController::class, 'storeGrn'])  ->middleware($buy)->name('api.restaurant.outsource.grns.store');
    Route::get('/outsource/grns/{grn}/returnable',   [OutsourceApiController::class, 'returnable'])->middleware($buy)->name('api.restaurant.outsource.grns.returnable');
    Route::post('/outsource/grns/{grn}/return',      [OutsourceApiController::class, 'returnGrn']) ->middleware($buy)->name('api.restaurant.outsource.grns.return');

    // Wastage: everything thrown away, one entry per event ({id} = its first stock movement, o + number for an outsourced dish)
    Route::get('/waste',      [WasteApiController::class, 'index'])->middleware($stock)->name('api.restaurant.waste.index');
    Route::get('/waste/{id}', [WasteApiController::class, 'show']) ->middleware($stock)->where('id', 'o?[0-9]+')->name('api.restaurant.waste.show');

});
