<?php

use Illuminate\Support\Facades\Route;
use Modules\Business\Http\Controllers\BranchController;
use Modules\Business\Http\Controllers\BusinessController;
use Modules\Business\Http\Controllers\BusinessGoogleBusinessProfileController;
use Modules\Business\Http\Controllers\BusinessInvitationController;
use Modules\Business\Http\Controllers\BusinessLogoGenerationController;
use Modules\Business\Http\Controllers\BusinessRoleController;
use Modules\Business\Http\Controllers\BusinessUserController;
use Modules\Business\Http\Controllers\GetStartedController;
use Modules\Business\Http\Controllers\PublicCustomerController;
use Modules\Business\Http\Controllers\PublicPageController;

// Public business profile page managed from the desktop account menu → Business Profile.
// Lives at the site root (/{slug}). ->fallback() makes the router try these only after
// every other route, so app URLs (/login, /business/...) always win; slugs that clash
// with a top-level app path are refused by BusinessPublicPageService::isReservedSlug().
Route::get('/{slug}', [PublicPageController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->fallback()
    ->name('business.public-page');
// Signed preview link from the desktop editor (shows the page before it is published).
Route::get('/{slug}/preview', [PublicPageController::class, 'preview'])
    ->where('slug', '[a-z0-9-]+')
    ->middleware('signed')
    ->fallback()
    ->name('business.public-page.preview');
// Customer accounts on the public page: sign up / in with name, phone and password,
// profile, password and complaints. Fallback for the same reason as the page itself.
Route::prefix('/{slug}/account')
    ->where(['slug' => '[a-z0-9-]+'])
    ->controller(PublicCustomerController::class)
    ->name('business.public-page.account.')
    ->group(function (): void {
        Route::post('register',  'register') ->middleware('throttle:10,1')->fallback()->name('register');
        Route::post('login',     'login')    ->middleware('throttle:10,1')->fallback()->name('login');
        Route::post('logout',    'logout')   ->fallback()->name('logout');
        Route::post('profile',   'profile')  ->middleware('throttle:20,1')->fallback()->name('profile');
        Route::post('password',  'password') ->middleware('throttle:10,1')->fallback()->name('password');
        Route::post('complaint', 'complaint')->middleware('throttle:5,1')->fallback()->name('complaint');
        // Complaint chat: the window polls for new messages and sends new ones
        Route::get ('complaints/{complaint}/messages', 'messages')   ->whereNumber('complaint')->middleware('throttle:60,1')->fallback()->name('complaint.messages');
        Route::post('complaints/{complaint}/messages', 'sendMessage')->whereNumber('complaint')->middleware('throttle:20,1')->fallback()->name('complaint.messages.send');
    });

// Team invitation link from the email — public: the invitee may not have an account yet.
Route::get('/invitations/{token}', [BusinessInvitationController::class, 'show'])
    ->where('token', '[A-Za-z0-9]+')
    ->name('business.invitations.show');
Route::post('/invitations/{token}', [BusinessInvitationController::class, 'accept'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:10,1')
    ->name('business.invitations.accept');

Route::middleware(['auth'])->group(function (): void {
    Route::get('/business/map', [BusinessController::class, 'map'])->name('business.map');
    Route::get('/business/profile', [BusinessController::class, 'profile'])->name('business.profile');
    Route::post('/business/profile/brand', [BusinessController::class, 'updateBrand'])->name('business.profile.brand.update');
    Route::get('/business/profile/google-business/locations', [BusinessGoogleBusinessProfileController::class, 'locations'])
        ->middleware('throttle:30,1')
        ->name('business.profile.google.locations');
    Route::post('/business/profile/google-business/link', [BusinessGoogleBusinessProfileController::class, 'link'])
        ->middleware('throttle:20,1')
        ->name('business.profile.google.link');
    Route::post('/business/profile/google-business/unlink', [BusinessGoogleBusinessProfileController::class, 'unlink'])
        ->middleware('throttle:30,1')
        ->name('business.profile.google.unlink');
    Route::post('/business/profile/google-business/import', [BusinessGoogleBusinessProfileController::class, 'importDescription'])
        ->middleware('throttle:15,1')
        ->name('business.profile.google.import');
    Route::post('/business/profile/brand/copy', [BusinessController::class, 'generateBrandCopy'])
        ->middleware('throttle:25,1')
        ->name('business.profile.brand.copy.generate');
    Route::post('/business/profile/logo', [BusinessController::class, 'updateLogo'])->name('business.profile.logo.store');
    Route::post('/business/profile/logo/creator', [BusinessController::class, 'storeCreatorLogo'])->name('business.profile.logo.creator');
    Route::delete('/business/profile/logo', [BusinessController::class, 'destroyLogo'])->name('business.profile.logo.destroy');

    Route::post('/business/profile/logo/generate', [BusinessLogoGenerationController::class, 'dispatch'])->name('business.profile.logo.generate');
    Route::get('/business/profile/logo/generation/{uuid}', [BusinessLogoGenerationController::class, 'status'])->name('business.profile.logo.generation.status');
    Route::post('/business/profile/logo/generation/apply', [BusinessLogoGenerationController::class, 'apply'])->name('business.profile.logo.generation.apply');

    Route::post('/business/onboarding', [BusinessController::class, 'storeOnboarding'])->name('business.onboarding.store');
    Route::post('/business/features', [BusinessController::class, 'updateFeatures'])->name('business.features.update');

    // User management
    Route::get('/business/users', [BusinessUserController::class, 'index'])->name('business.users.index');
    Route::post('/business/users', [BusinessUserController::class, 'store'])->name('business.users.store');
    Route::put('/business/users/{member}', [BusinessUserController::class, 'update'])->name('business.users.update');
    Route::delete('/business/users/{member}', [BusinessUserController::class, 'destroy'])->name('business.users.destroy');

    // Role management
    Route::get('/business/roles', [BusinessRoleController::class, 'index'])->name('business.roles.index');
    Route::post('/business/roles', [BusinessRoleController::class, 'store'])->name('business.roles.store');
    Route::put('/business/roles/{role}', [BusinessRoleController::class, 'update'])->name('business.roles.update');
    Route::delete('/business/roles/{role}', [BusinessRoleController::class, 'destroy'])->name('business.roles.destroy');
    Route::post('/business/warehouse-intro', [BusinessController::class, 'acknowledgeWarehouseIntro'])
        ->name('business.warehouse-intro.store');

    Route::get('/business/setup-location', [BranchController::class, 'singleLocationSetup'])
        ->name('business.single-branch.setup');

    Route::get('/business/get-started', [BusinessController::class, 'platformChoice'])
        ->name('business.platform-choice');
    Route::get('/business/get-started/community', [GetStartedController::class, 'community'])
        ->name('business.get-started.community');
    Route::get('/business/get-started/support', [GetStartedController::class, 'support'])
        ->name('business.get-started.support');
    Route::get('/business/get-started/billing', [GetStartedController::class, 'billing'])
        ->name('business.get-started.billing');

    Route::get('/branches', [BranchController::class, 'index'])->name('business.branches.index');
    Route::post('/branches', [BranchController::class, 'store'])->name('business.branches.store');
    Route::get('/branches/{branch}/edit', [BranchController::class, 'edit'])->name('business.branches.edit');
    Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('business.branches.update');
    Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->name('business.branches.destroy');
});
