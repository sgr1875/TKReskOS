<?php

use Modules\Delivery\Http\Controllers\Api\V1\DeliveryController;
use Modules\Delivery\Http\Controllers\Api\V1\DeliveryPricingController;
use Modules\Delivery\Http\Controllers\Api\V1\DeliverySettingsController;
use Modules\Delivery\Http\Controllers\Api\V1\DriverOnboardingController;
use Modules\Delivery\Http\Controllers\Api\V1\FinancialsController;
use Modules\Delivery\Http\Controllers\Api\V1\IncentiveSettingsController;
use Modules\Delivery\Http\Controllers\Api\V1\MessageTemplateController;
use Modules\Delivery\Http\Controllers\Api\V1\OperationsController;
use Modules\Delivery\Http\Controllers\Api\V1\RiderAppController;
use Modules\Delivery\Http\Controllers\Api\V1\RiderController;
use Modules\Delivery\Http\Middleware\AuthenticateRider;
use Modules\Delivery\Services\DriverOnboardingService;
use Illuminate\Support\Facades\Route;

Route::controller(DeliveryController::class)->prefix('deliveries')->group(function () {
    Route::get('/', 'index')->middleware('can:admin.deliveries.index');
    Route::post('/', 'store')->middleware('can:admin.deliveries.create');
    Route::post('{id}/assign', 'assign')->whereNumber('id')->middleware('can:admin.deliveries.edit');
    Route::post('{id}/status', 'status')->whereNumber('id')->middleware('can:admin.deliveries.edit');
    Route::get('{id}', 'show')->whereNumber('id')->middleware('can:admin.deliveries.index');
    Route::post('{id}/pause', 'pause')->whereNumber('id')->middleware('can:admin.deliveries.edit');
    Route::post('{id}/resume', 'resume')->whereNumber('id')->middleware('can:admin.deliveries.edit');
    Route::post('{id}/retry', 'retry')->whereNumber('id')->middleware('can:admin.deliveries.edit');
    Route::get('{id}/proof', 'proof')->whereNumber('id')->middleware('can:admin.deliveries.index');
});

Route::controller(DeliverySettingsController::class)->prefix('delivery-settings')->group(function () {
    Route::get('/', 'show')->middleware('can:admin.deliveries.index');
    Route::put('/', 'update')->middleware('can:admin.deliveries.edit');
});

Route::controller(IncentiveSettingsController::class)->prefix('delivery-incentives')->group(function () {
    Route::get('/', 'show')->middleware('can:admin.delivery_riders.index');
    Route::put('/', 'update')->middleware('can:admin.delivery_riders.edit');
});

Route::controller(FinancialsController::class)->prefix('delivery-financials')->group(function () {
    Route::get('summary', 'summary')->middleware('can:admin.delivery_riders.index');
    Route::get('riders/{riderId}', 'ledger')->whereNumber('riderId')->middleware('can:admin.delivery_riders.index');
    Route::post('cod-handovers', 'recordHandover')->middleware('can:admin.delivery_riders.edit');
    Route::post('earnings/{id}/void', 'voidEarning')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
    Route::post('payouts', 'createPayout')->middleware('can:admin.delivery_riders.edit');
    Route::get('issues', 'issues')->middleware('can:admin.delivery_riders.index');
    Route::post('issues', 'raiseIssue')->middleware('can:admin.delivery_riders.edit');
    Route::post('issues/{id}/resolve', 'resolveIssue')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
    Route::get('analytics', 'analytics')->middleware('can:admin.delivery_riders.index');
});

Route::controller(OperationsController::class)->prefix('delivery-ops')->group(function () {
    Route::get('dashboard', 'dashboard')->middleware('can:admin.deliveries.index');
    Route::get('tracking', 'tracking')->middleware('can:admin.deliveries.index');
});

Route::controller(DeliveryPricingController::class)->prefix('delivery-pricing')->group(function () {
    Route::get('zones', 'zones')->middleware('can:admin.delivery_riders.index');
    Route::post('zones', 'storeZone')->middleware('can:admin.delivery_riders.edit');
    Route::put('zones/{id}', 'updateZone')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
    Route::delete('zones/{id}', 'destroyZone')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
    Route::get('surcharges', 'surcharges')->middleware('can:admin.delivery_riders.index');
    Route::post('surcharges', 'storeSurcharge')->middleware('can:admin.delivery_riders.edit');
    Route::put('surcharges/{id}', 'updateSurcharge')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
    Route::delete('surcharges/{id}', 'destroySurcharge')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
});

Route::controller(MessageTemplateController::class)->prefix('delivery-message-templates')->group(function () {
    Route::get('/', 'index')->middleware('can:admin.delivery_riders.index');
    Route::put('{key}', 'update')->where('key', '[a-z_]+')->middleware('can:admin.delivery_riders.edit');
    Route::delete('{key}', 'reset')->where('key', '[a-z_]+')->middleware('can:admin.delivery_riders.edit');
    Route::post('{key}/preview', 'preview')->where('key', '[a-z_]+')->middleware('can:admin.delivery_riders.index');
});

Route::controller(RiderController::class)->prefix('delivery-riders')->group(function () {
    Route::get('/', 'index')->middleware('can:admin.delivery_riders.index');
    Route::post('/', 'store')->middleware('can:admin.delivery_riders.create');
    Route::patch('{id}', 'update')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
    Route::delete('{id}', 'destroy')->whereNumber('id')->middleware('can:admin.delivery_riders.destroy');
    Route::post('{id}/approve', 'approve')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
    Route::post('{id}/send-stats', 'sendStats')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
    Route::post('{id}/reject', 'reject')->whereNumber('id')->middleware('can:admin.delivery_riders.edit');
    Route::get('{id}/documents/{type}', 'document')->whereNumber('id')->whereIn('type', DriverOnboardingService::DOCUMENT_TYPES)->middleware('can:admin.delivery_riders.index');
});

// Driver self sign-up and PIN recovery. Public, rate limited; phone ownership is proven by a WhatsApp code.
Route::prefix('driver-onboarding')->withoutMiddleware('auth')->controller(DriverOnboardingController::class)->group(function () {
    Route::post('signup', 'requestSignup')->middleware('throttle:10,1');
    Route::post('signup/verify', 'verifySignup')->middleware('throttle:20,1');
    Route::get('status', 'status');
    Route::post('documents', 'documents')->middleware('throttle:10,1');
    Route::post('pin/request', 'requestPinReset')->middleware('throttle:10,1');
    Route::post('pin/reset', 'resetPin')->middleware('throttle:20,1');
});

// Rider app uses its own bearer token (AuthenticateRider), not the staff login.
Route::prefix('rider')->withoutMiddleware('auth')->group(function () {
    Route::controller(RiderAppController::class)->group(function () {
        Route::post('login', 'login')->middleware('throttle:10,1');
        Route::middleware(AuthenticateRider::class)->group(function () {
            Route::get('deliveries', 'deliveries');
            Route::post('deliveries/{id}/status', 'update')->whereNumber('id');
            Route::post('online', 'online');
            Route::post('location', 'location');
            Route::get('offers', 'offers');
            Route::post('offers/{offerId}/accept', 'accept')->whereNumber('offerId');
            Route::post('offers/{offerId}/reject', 'reject')->whereNumber('offerId');
            Route::post('device', 'device');
            Route::get('stats', 'stats');
            Route::get('earnings', 'earnings');
            Route::get('payouts', 'payouts');
            Route::get('payout-issues', 'payoutIssues');
            Route::post('payout-issues', 'raisePayoutIssue')->middleware('throttle:20,1');
            Route::post('deliveries/{id}/proof', 'proof')->whereNumber('id')->middleware('throttle:30,1');
        });
    });
});

// Public storefront menu for thayar.in (read-only, same list and prices as the online checkout).
Route::get('public/website-menu', [\Modules\Delivery\Http\Controllers\Api\V1\PublicWebsiteMenuController::class, 'index'])
    ->withoutMiddleware('auth')
    ->middleware('throttle:120,1');
