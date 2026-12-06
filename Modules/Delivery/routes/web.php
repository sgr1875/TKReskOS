<?php

use Illuminate\Support\Facades\Route;
use Modules\Delivery\Http\Controllers\DeliveryPageController;
use Modules\Delivery\Http\Controllers\WebsiteAccountController;
use Modules\Delivery\Http\Controllers\WebsiteController;

// Staff pages (standalone, like the kiosk). Each one is behind its own permission.
Route::middleware(['web'])->prefix('delivery')->name('delivery.')->group(function () {
    Route::get('dispatch', [DeliveryPageController::class, 'dispatch'])->name('dispatch');
    Route::get('drivers', [DeliveryPageController::class, 'drivers'])->name('drivers');
});

// Driver app: a mobile page with its own sign-in (phone + PIN). No staff login required.
Route::get('rider', [DeliveryPageController::class, 'rider'])->name('delivery.rider');

// Driver self sign-up page (public). Documents are uploaded here and reviewed by staff.
// Lives under /rider because the SPA already owns /driver.
Route::get('rider/join', [DeliveryPageController::class, 'join'])->name('delivery.join');

// Customer website (public). Prices and availability are checked on the server.
Route::prefix('order')->name('website.')->group(function () {
    Route::get('/', [WebsiteController::class, 'page'])->name('page');
    Route::post('api/quote', [WebsiteController::class, 'quote'])->middleware('throttle:60,1');
    Route::post('api/verify-phone', [WebsiteController::class, 'verifyPhone'])->middleware('throttle:30,1');
    Route::post('api/place', [WebsiteController::class, 'place'])->middleware('throttle:20,1');
    Route::post('api/reference', [WebsiteController::class, 'reference'])->middleware('throttle:20,1');
    Route::post('api/notify', [WebsiteController::class, 'notify'])->middleware('throttle:20,1');
    Route::get('api/csrf', function () {
        return response()->json(['token' => csrf_token()]);
    })->middleware('throttle:60,1');
    Route::get('api/status', [WebsiteController::class, 'status'])->middleware('throttle:60,1');
    Route::get('api/account', [WebsiteAccountController::class, 'me'])->middleware('throttle:60,1');
    Route::post('api/account/code', [WebsiteAccountController::class, 'requestCode'])->middleware('throttle:10,1');
    Route::post('api/account/verify', [WebsiteAccountController::class, 'verify'])->middleware('throttle:20,1');
    Route::post('api/account/logout', [WebsiteAccountController::class, 'logout'])->middleware('throttle:20,1');
    Route::post('api/account/profile', [WebsiteAccountController::class, 'updateProfile'])->middleware('throttle:20,1');
    Route::post('api/account/redeem', [WebsiteAccountController::class, 'redeem'])->middleware('throttle:20,1');
    Route::get('api/account/addresses', [WebsiteAccountController::class, 'addresses'])->middleware('throttle:60,1');
    Route::post('api/account/addresses', [WebsiteAccountController::class, 'storeAddress'])->middleware('throttle:30,1');
    Route::delete('api/account/addresses/{addressId}', [WebsiteAccountController::class, 'destroyAddress'])->whereNumber('addressId')->middleware('throttle:30,1');
    Route::post('api/account/addresses/{addressId}/default', [WebsiteAccountController::class, 'defaultAddress'])->whereNumber('addressId')->middleware('throttle:30,1');
    Route::get('api/account/orders', [WebsiteAccountController::class, 'orders'])->middleware('throttle:60,1');
    Route::get('api/spin', [\Modules\Delivery\Http\Controllers\WebsiteSpinController::class, 'show'])->middleware('throttle:60,1');
    Route::post('api/spin', [\Modules\Delivery\Http\Controllers\WebsiteSpinController::class, 'spin'])->middleware('throttle:20,1');
});
