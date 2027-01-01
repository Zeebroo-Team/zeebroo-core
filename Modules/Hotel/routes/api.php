<?php

use Illuminate\Support\Facades\Route;
use Modules\Hotel\Http\Controllers\Api\AlertApiController;
use Modules\Hotel\Http\Controllers\Api\BillApiController;
use Modules\Hotel\Http\Controllers\Api\BookingApiController;
use Modules\Hotel\Http\Controllers\Api\BookingImportApiController;
use Modules\Hotel\Http\Controllers\Api\CompanyApiController;
use Modules\Hotel\Http\Controllers\Api\EmptyNightApiController;
use Modules\Hotel\Http\Controllers\Api\FoodOrderApiController;
use Modules\Hotel\Http\Controllers\Api\FrontDeskApiController;
use Modules\Hotel\Http\Controllers\Api\GuestPageApiController;
use Modules\Hotel\Http\Controllers\Api\GuestRequestApiController;
use Modules\Hotel\Http\Controllers\Api\HousekeepingApiController;
use Modules\Hotel\Http\Controllers\Api\InvoiceApiController;
use Modules\Hotel\Http\Controllers\Api\MessageApiController;
use Modules\Hotel\Http\Controllers\Api\OverviewApiController;
use Modules\Hotel\Http\Controllers\Api\PurchaseApiController;
use Modules\Hotel\Http\Controllers\Api\RateApiController;
use Modules\Hotel\Http\Controllers\Api\ReportApiController;
use Modules\Hotel\Http\Controllers\Api\RoomApiController;
use Modules\Hotel\Http\Controllers\Api\StockApiController;
use Modules\Hotel\Http\Controllers\Api\RoomProblemApiController;
use Modules\Hotel\Http\Controllers\Api\TourApiController;
use Modules\Hotel\Http\Controllers\Api\TourRequestApiController;
use Modules\Hotel\Http\Controllers\Api\WebsitePayoutApiController;
use Modules\Hotel\Services\HotelReportService;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;
use Modules\Pos\Http\Middleware\PosIdempotency;

// EnsureFeatureInPlan: only packages that include Hotel Management can use it.
// Staff also need the hotel_rooms, hotel_bookings, hotel_front_desk, hotel_housekeeping, hotel_tours, hotel_companies or hotel_reports permission (checked in the controllers).
// PosIdempotency: the same action sent twice (Idempotency-Key header, see electron_app/renderer/js/api.js) runs once.
Route::middleware(['auth:sanctum', EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class, PosIdempotency::class])
    ->prefix('hotel')->name('hotel.')->group(function (): void {
        Route::get('/rooms',           [RoomApiController::class, 'index'])->name('rooms.index');
        Route::post('/rooms',          [RoomApiController::class, 'store'])->name('rooms.store');
        Route::put('/rooms/{room}',    [RoomApiController::class, 'update'])->whereNumber('room')->name('rooms.update');
        Route::delete('/rooms/{room}', [RoomApiController::class, 'destroy'])->whereNumber('room')->name('rooms.destroy');
        Route::patch('/rooms/{room}/status', [RoomApiController::class, 'status'])->whereNumber('room')->name('rooms.status');

        // The hotel right now
        Route::get('/overview', OverviewApiController::class)->name('overview');

        // The red numbers on the tabs
        Route::get('/alerts', AlertApiController::class)->name('alerts');
        Route::get('/alerts/guest', [GuestPageApiController::class, 'news'])->name('alerts.guest'); // new requests from the guest page

        // The guest page behind the QR code in a room (the page itself: routes/guest.php)
        Route::get('/guest-page', [GuestPageApiController::class, 'show'])->name('guest-page.show');
        Route::put('/guest-page', [GuestPageApiController::class, 'update'])->name('guest-page.update');
        Route::post('/guest-page/preview', [GuestPageApiController::class, 'preview'])->name('guest-page.preview');
        Route::post('/guest-page/codes', [GuestPageApiController::class, 'codes'])->name('guest-page.codes');
        Route::post('/guest-page/rooms/{room}/new-qr', [GuestPageApiController::class, 'renew'])->whereNumber('room')->name('guest-page.renew');
        Route::post('/stays/{stay}/guest-code', [GuestPageApiController::class, 'newCode'])->whereNumber('stay')->name('stays.guest-code');

        // Reservations and calendar
        Route::get('/calendar',     [BookingApiController::class, 'calendar'])->name('calendar');
        Route::get('/availability', [BookingApiController::class, 'availability'])->name('availability');
        Route::get('/price-items',  [BookingApiController::class, 'priceItems'])->name('price-items'); // Price Check window
        Route::get('/guests',       [BookingApiController::class, 'guests'])->name('guests');
        Route::get('/bookings',           [BookingApiController::class, 'index'])->name('bookings.index');
        Route::post('/bookings',          [BookingApiController::class, 'store'])->name('bookings.store');
        Route::get('/bookings/{booking}', [BookingApiController::class, 'show'])->whereNumber('booking')->name('bookings.show');
        Route::put('/bookings/{booking}', [BookingApiController::class, 'update'])->whereNumber('booking')->name('bookings.update');
        Route::put('/bookings/{booking}/guest', [BookingApiController::class, 'guest'])->whereNumber('booking')->name('bookings.guest');
        Route::patch('/bookings/{booking}/status', [BookingApiController::class, 'status'])->whereNumber('booking')->name('bookings.status');

        // Bookings from a CSV or Excel file
        Route::post('/booking-import/read',  [BookingImportApiController::class, 'read'])->name('booking-import.read');
        Route::post('/booking-import/check', [BookingImportApiController::class, 'check'])->name('booking-import.check');
        Route::post('/booking-import',       [BookingImportApiController::class, 'store'])->name('booking-import.store');

        // Front desk
        Route::get('/front-desk',       [FrontDeskApiController::class, 'index'])->name('front-desk');
        Route::get('/front-desk/rooms', [FrontDeskApiController::class, 'rooms'])->name('front-desk.rooms');
        Route::post('/bookings/{booking}/check-in',      [FrontDeskApiController::class, 'checkIn'])->whereNumber('booking')->name('bookings.check-in');
        Route::post('/bookings/{booking}/undo-check-in', [FrontDeskApiController::class, 'undoCheckIn'])->whereNumber('booking')->name('bookings.undo-check-in');
        Route::post('/bookings/{booking}/check-out',     [FrontDeskApiController::class, 'checkOut'])->whereNumber('booking')->name('bookings.check-out');
        Route::get('/bookings/{booking}/departure',      [FrontDeskApiController::class, 'quoteDeparture'])->whereNumber('booking')->name('bookings.departure.quote');
        Route::put('/bookings/{booking}/departure',      [FrontDeskApiController::class, 'changeDeparture'])->whereNumber('booking')->name('bookings.departure');
        Route::get('/bookings/{booking}/guest-count',    [FrontDeskApiController::class, 'quoteGuests'])->whereNumber('booking')->name('bookings.guest-count.quote');
        Route::put('/bookings/{booking}/guest-count',    [FrontDeskApiController::class, 'changeGuests'])->whereNumber('booking')->name('bookings.guest-count');
        Route::get('/bookings/{booking}/rooms',          [FrontDeskApiController::class, 'quoteRoom'])->whereNumber('booking')->name('bookings.rooms.quote');
        Route::post('/bookings/{booking}/rooms',         [FrontDeskApiController::class, 'addRoom'])->whereNumber('booking')->name('bookings.rooms.add');
        Route::get('/stays/{stay}/move',                 [FrontDeskApiController::class, 'quoteMove'])->whereNumber('stay')->name('stays.move.quote');
        Route::post('/stays/{stay}/move',                [FrontDeskApiController::class, 'move'])->whereNumber('stay')->name('stays.move');

        // Housekeeping: the rooms to clean today
        Route::get('/housekeeping',           [HousekeepingApiController::class, 'index'])->name('housekeeping');
        Route::post('/housekeeping/assign',   [HousekeepingApiController::class, 'assign'])->name('housekeeping.assign');
        Route::put('/housekeeping/settings',  [HousekeepingApiController::class, 'settings'])->name('housekeeping.settings');
        Route::get('/housekeeping/history',   [HousekeepingApiController::class, 'history'])->name('housekeeping.history');
        Route::get('/housekeeping/problems',  [RoomProblemApiController::class, 'index'])->name('housekeeping.problems');
        Route::post('/housekeeping/problems', [RoomProblemApiController::class, 'store'])->name('housekeeping.problems.store');
        Route::post('/housekeeping/problems/{problem}/fix',    [RoomProblemApiController::class, 'fix'])->whereNumber('problem')->name('housekeeping.problems.fix');
        Route::post('/housekeeping/problems/{problem}/reopen', [RoomProblemApiController::class, 'reopen'])->whereNumber('problem')->name('housekeeping.problems.reopen');
        foreach (['start', 'finish', 'undo'] as $action) {
            Route::post("/housekeeping/{room}/$action", [HousekeepingApiController::class, $action])->whereNumber('room')->name("housekeeping.$action");
        }

        // What guests in the rooms ask for
        Route::get('/requests',  [GuestRequestApiController::class, 'index'])->name('requests.index');
        Route::post('/requests', [GuestRequestApiController::class, 'store'])->name('requests.store');
        foreach (['accept', 'give', 'finish', 'lost', 'cancel'] as $action) {
            Route::post("/requests/{guestRequest}/$action", [GuestRequestApiController::class, $action])->whereNumber('guestRequest')->name("requests.$action");
        }

        // Food that guests order on the guest page: it waits for an answer of the staff
        Route::get('/food-orders', [FoodOrderApiController::class, 'index'])->name('food-orders.index');
        Route::post('/food-orders/{food}/accept', [FoodOrderApiController::class, 'accept'])->whereNumber('food')->name('food-orders.accept');
        Route::post('/food-orders/{food}/decline', [FoodOrderApiController::class, 'decline'])->whereNumber('food')->name('food-orders.decline');
        Route::get('/tour-requests', [TourRequestApiController::class, 'index'])->name('tour-requests.index');
        Route::post('/tour-requests/{ask}/accept', [TourRequestApiController::class, 'accept'])->whereNumber('ask')->name('tour-requests.accept');
        Route::post('/tour-requests/{ask}/decline', [TourRequestApiController::class, 'decline'])->whereNumber('ask')->name('tour-requests.decline');

        // The guest's bill
        Route::get('/bookings/{booking}/bill',        [BillApiController::class, 'show'])->whereNumber('booking')->name('bookings.bill');
        Route::post('/bookings/{booking}/charges',    [BillApiController::class, 'addCharge'])->whereNumber('booking')->name('bookings.charges.store');
        Route::post('/bookings/{booking}/charges/{charge}/remove', [BillApiController::class, 'removeCharge'])->whereNumber(['booking', 'charge'])->name('bookings.charges.remove');
        Route::post('/bookings/{booking}/restaurant-bills/{bill}/remove', [BillApiController::class, 'removeRestaurantBill'])->whereNumber(['booking', 'bill'])->name('bookings.restaurant-bills.remove');
        Route::put('/bookings/{booking}/discount',    [BillApiController::class, 'setDiscount'])->whereNumber('booking')->name('bookings.discount');
        Route::delete('/bookings/{booking}/discount', [BillApiController::class, 'removeDiscount'])->whereNumber('booking')->name('bookings.discount.remove');

        Route::put('/bookings/{booking}/source',      [BillApiController::class, 'source'])->whereNumber('booking')->name('bookings.source');
        Route::put('/bookings/{booking}/bill-to',     [BillApiController::class, 'billTo'])->whereNumber('booking')->name('bookings.bill-to');

        foreach (['pay' => 'payments', 'giveBack' => 'give-back', 'reopen' => 'reopen', 'close' => 'close'] as $action => $path) {
            Route::post("/bookings/{booking}/bill/$path", [BillApiController::class, $action])->whereNumber('booking')->name("bookings.bill.$path");
        }

        // Messages to the guest, and their texts
        Route::get('/bookings/{booking}/messages',  [MessageApiController::class, 'index'])->whereNumber('booking')->name('bookings.messages');
        Route::post('/bookings/{booking}/messages', [MessageApiController::class, 'send'])->whereNumber('booking')->middleware('throttle:60,1')->name('bookings.messages.send');
        // The same text to several guests in the hotel, one request for each; its own limit, a big hotel has many guests
        Route::post('/bookings/{booking}/notice', [MessageApiController::class, 'notice'])->whereNumber('booking')->middleware('throttle:200,1,hotel-notice')->name('bookings.notice');
        Route::get('/message-settings', [MessageApiController::class, 'settings'])->name('message-settings');
        Route::put('/message-settings', [MessageApiController::class, 'saveSettings'])->name('message-settings.update');

        Route::get('/reports/{report}', [ReportApiController::class, 'show'])->whereIn('report', HotelReportService::keys())->name('reports.show');
        Route::get('/reports/{report}/{format}', [ReportApiController::class, 'download'])->whereIn('report', HotelReportService::keys())->whereIn('format', ['pdf', 'csv'])->name('reports.download');

        // Tour and taxi desk
        Route::prefix('tours')->name('tours.')->controller(TourApiController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/guests', 'guests')->name('guests');
            Route::get('/booking/{booking}', 'forBooking')->whereNumber('booking')->name('booking');
            Route::put('/{tour}', 'update')->whereNumber('tour')->name('update');
            Route::post('/{tour}/status', 'status')->whereNumber('tour')->name('status');
            Route::get('/services', 'services')->name('services');
            Route::post('/services', 'storeService')->name('services.store');
            Route::put('/services/{service}', 'updateService')->whereNumber('service')->name('services.update');
            Route::delete('/services/{service}', 'destroyService')->whereNumber('service')->name('services.destroy');
            Route::get('/companies', 'companies')->name('companies');
            Route::post('/companies', 'storeCompany')->name('companies.store');
            Route::get('/companies/{company}', 'company')->whereNumber('company')->name('companies.show');
            Route::put('/companies/{company}', 'updateCompany')->whereNumber('company')->name('companies.update');
            Route::delete('/companies/{company}', 'destroyCompany')->whereNumber('company')->name('companies.destroy');
            Route::get('/companies/{company}/payments', 'payments')->whereNumber('company')->name('companies.payments');
            Route::post('/companies/{company}/payments', 'pay')->whereNumber('company')->name('companies.pay');
        });

        // Travel agents and companies with their own room prices
        Route::get('/companies',              [CompanyApiController::class, 'index'])->name('companies.index');
        Route::post('/companies',             [CompanyApiController::class, 'store'])->name('companies.store');
        Route::put('/companies/{company}',    [CompanyApiController::class, 'update'])->whereNumber('company')->name('companies.update');
        Route::delete('/companies/{company}', [CompanyApiController::class, 'destroy'])->whereNumber('company')->name('companies.destroy');

        // Their monthly invoices
        Route::get('/invoices',                     [InvoiceApiController::class, 'index'])->name('invoices.index');
        Route::post('/invoices',                    [InvoiceApiController::class, 'store'])->name('invoices.store');
        Route::get('/invoices/{invoice}',           [InvoiceApiController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
        Route::post('/invoices/{invoice}/payments', [InvoiceApiController::class, 'pay'])->whereNumber('invoice')->name('invoices.pay');
        Route::post('/invoices/{invoice}/email',    [InvoiceApiController::class, 'email'])->whereNumber('invoice')->middleware('throttle:60,1')->name('invoices.email');
        Route::post('/invoices/{invoice}/cancel',   [InvoiceApiController::class, 'cancel'])->whereNumber('invoice')->name('invoices.cancel');

        // Money from Booking.com and other websites
        Route::get('/websites',                        [WebsitePayoutApiController::class, 'index'])->name('websites.index');
        Route::post('/websites/payouts',               [WebsitePayoutApiController::class, 'store'])->name('websites.payouts.store');
        Route::get('/websites/payouts/{payout}',       [WebsitePayoutApiController::class, 'show'])->whereNumber('payout')->name('websites.payouts.show');
        Route::post('/websites/payouts/{payout}/undo', [WebsitePayoutApiController::class, 'undo'])->whereNumber('payout')->name('websites.payouts.undo');

        // Empty night filler: special prices for nights with free rooms
        Route::get('/empty-nights',          [EmptyNightApiController::class, 'index'])->name('empty-nights');
        Route::post('/empty-nights',         [EmptyNightApiController::class, 'store'])->name('empty-nights.store');
        Route::post('/empty-nights/remove',  [EmptyNightApiController::class, 'remove'])->name('empty-nights.remove');
        Route::put('/empty-nights/settings', [EmptyNightApiController::class, 'saveSettings'])->name('empty-nights.settings');

        // Stock of one item in Services & Items
        Route::get('/charge-items/{item}/stock',  [StockApiController::class, 'show'])->whereNumber('item')->name('charge-items.stock');
        Route::post('/charge-items/{item}/stock', [StockApiController::class, 'store'])->whereNumber('item')->name('charge-items.stock.store');

        // Buying those items: GRNs, also in Inventory > Goods Receive
        Route::get('/purchases',        [PurchaseApiController::class, 'index'])->name('purchases.index');
        Route::post('/purchases',       [PurchaseApiController::class, 'store'])->name('purchases.store');
        Route::get('/purchases/items',  [PurchaseApiController::class, 'items'])->name('purchases.items');
        Route::get('/purchases/{grn}/returnable', [PurchaseApiController::class, 'returnable'])->whereNumber('grn')->name('purchases.returnable');
        Route::post('/purchases/{grn}/return',    [PurchaseApiController::class, 'giveBack'])->whereNumber('grn')->name('purchases.return');

        // Room types, seasonal rates, packages, the services and items guests can ask for, and the bill settings
        Route::get('/rates', [RateApiController::class, 'index'])->name('rates.index');
        Route::put('/billing', [RateApiController::class, 'updateBilling'])->name('billing.update');
        Route::put('/currencies', [RateApiController::class, 'updateCurrencies'])->name('currencies.update');
        foreach (['room-types' => 'Type', 'seasons' => 'Season', 'packages' => 'Package', 'charge-items' => 'Item'] as $path => $kind) {
            $param = strtolower($kind);
            Route::post("/$path",             [RateApiController::class, "store$kind"])->name("$path.store");
            Route::put("/$path/{{$param}}",    [RateApiController::class, "update$kind"])->whereNumber($param)->name("$path.update");
            Route::delete("/$path/{{$param}}", [RateApiController::class, "destroy$kind"])->whereNumber($param)->name("$path.destroy");
        }
    });
