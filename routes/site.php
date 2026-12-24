<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\SiteController;
use App\Http\Middleware\FromSite;
use Illuminate\Support\Facades\Route;

// The website that sells this tool. It has no session here; every call is signed.
Route::prefix('site')->middleware(FromSite::class)->group(function () {
    Route::post('setup', [SiteController::class, 'setup']);
    Route::post('setup/save', [SiteController::class, 'save']);
    Route::post('access-changed', [SiteController::class, 'changed']);
    Route::post('sign-out', [SiteController::class, 'leave']);
    Route::post('fonts', [SiteController::class, 'fonts']);
    Route::post('face', [SiteController::class, 'face']);
});

Route::prefix('site/admin')->middleware(FromSite::class)->group(function () {
    foreach (['branding', 'channels', 'report', 'overview', 'customers', 'customer', 'settings'] as $ask) {
        Route::post($ask, [AdminController::class, $ask]);
    }
});

Route::prefix('site/admin')->middleware(FromSite::class.':change')->group(function () {
    Route::post('branding/save', [AdminController::class, 'saveBranding']);
    Route::post('branding/back', [AdminController::class, 'brandingBack']);
    Route::post('channels/save', [AdminController::class, 'saveChannels']);
    Route::post('settings/save', [AdminController::class, 'saveSettings']);
    Route::post('customer/recheck', [AdminController::class, 'recheck']);
    Route::post('customer/suspend', [AdminController::class, 'suspend']);
    // Opening it is written down like a change.
    Route::post('customer/logs', [AdminController::class, 'look']);
});
