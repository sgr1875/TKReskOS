<?php

use Modules\Order\Http\Controllers\Api\V1\AggregatorAdminController;
use Modules\Order\Http\Controllers\Api\V1\AggregatorSettlementController;
use Modules\Order\Http\Controllers\Api\V1\AggregatorWebhookController;
use Modules\Order\Http\Controllers\Api\V1\OrderController;
use Modules\Order\Http\Controllers\Api\V1\PackingServingController;
use Modules\Order\Http\Controllers\Api\V1\PublicOrderStatusController;
use Modules\Order\Http\Controllers\Api\V1\PublicTokenBoardController;
use Modules\Order\Http\Controllers\Api\V1\ReasonController;
use Modules\Order\Http\Controllers\Api\V1\WhatsAppOrderController;
use Modules\Printer\Enum\PrintContentType;

Route::controller(OrderController::class)
    ->prefix('orders')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.orders.index');
        Route::get('/{orderId}/show', 'show')->middleware('can:admin.orders.show');
        Route::prefix('/{orderId}/print')
            ->middleware('permission:admin.orders.print|admin.orders.create|admin.orders.receive_payment')
            ->group(function () {
                Route::get('/', 'printMeta');
                Route::get('{type}/preview', 'previewPrint')
                    ->whereIn('type', PrintContentType::values());
            });
        Route::get('/{orderId}/edit', 'edit')->middleware('can:admin.orders.edit')->whereNumber('orderId');
        Route::post('/quote', 'quote')->middleware('can:admin.orders.create');
        Route::post('/{orderId}/quote', 'quote')->middleware('can:admin.orders.edit')->whereNumber('orderId');
        Route::post('/', 'store')->middleware('can:admin.orders.create');
        Route::put('/{orderId}', 'update')->middleware('can:admin.orders.edit')->whereNumber('orderId');
        Route::post('/{orderId}/cancel', 'cancel')->middleware('can:admin.orders.cancel');
        Route::post('/{orderId}/refund', 'refund')->middleware('can:admin.orders.refund');
        Route::get('/{orderId}/update-status/meta', 'getUpdateStatusMeta')
            ->middleware('permission:admin.orders.cancel|admin.orders.refund');
        Route::get('active', 'activeOrders')
            ->middleware('can:admin.orders.active');
        Route::get('upcoming', 'upcomingOrders')
            ->middleware('can:admin.orders.upcoming');

        Route::prefix('{orderId}/payments')
            ->middleware('can:admin.orders.receive_payment')
            ->group(function () {
                Route::post('', 'storePayment');
                Route::get('meta', 'getPaymentMeta');
            });

        Route::post('/{orderId}/complement', 'storeComplement')->middleware('can:admin.orders.receive_payment');
        Route::patch('/{orderId}/move-to-next-status', 'moveToNextStatus')->middleware('can:admin.orders.update_status');
    });

Route::controller(ReasonController::class)
    ->prefix('reasons')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.reasons.index');
        Route::get('/{id}', 'show')->middleware('permission:admin.reasons.show|admin.reasons.edit');
        Route::post('/', 'store')->middleware('can:admin.reasons.create');
        Route::put('/{id}', 'update')->middleware('can:admin.reasons.edit');
        Route::delete('/{ids}', 'destroy')->middleware('can:admin.reasons.destroy');
        Route::get('/form/meta', 'getFormMeta')->middleware('permission:admin.reasons.edit|admin.reasons.create');
    });

Route::controller(PackingServingController::class)
    ->prefix('packing-serving')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.products.index');
        Route::put('/{productId}', 'update')->whereNumber('productId')->middleware('can:admin.products.edit');
    });

// Customer order status (no login). The random token is the only key; see OrderStatusLinkService.
Route::controller(PublicOrderStatusController::class)
    ->prefix('public/orders')
    ->withoutMiddleware('auth')
    ->group(function () {
        Route::get('/{token}/status', 'show')
            ->where('token', '[A-Za-z0-9]{40,64}')
            ->middleware('throttle:60,1');
    });

// Public token board for a branch's counter screen (no login). Only token numbers and status are returned.
Route::controller(PublicTokenBoardController::class)
    ->prefix('public/tokens')
    ->withoutMiddleware('auth')
    ->group(function () {
        Route::get('/{branchId}', 'index')
            ->where('branchId', '[0-9]+')
            ->middleware('throttle:60,1');
    });

Route::controller(AggregatorWebhookController::class)
    ->prefix('aggregators')
    ->withoutMiddleware('auth')
    ->group(function () {
        // Signed by the platform (HMAC in X-Aggregator-Signature). The signature is the only credential.
        Route::post('/{platform}/webhook', 'receive')
            ->where('platform', 'swiggy|zomato')
            ->middleware('throttle:120,1');
    });

// Website orders only (today, per branch) and the staff actions on them. Each action notifies the customer on WhatsApp.
Route::controller(\Modules\Order\Http\Controllers\Api\V1\WebsiteOrderController::class)
    ->prefix('website-orders')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.orders.index');
        Route::post('{orderId}/accept', 'accept')->middleware('can:admin.orders.update_status');
        Route::post('{orderId}/confirm-payment', 'confirmPayment')->middleware('can:admin.orders.update_status');
        Route::post('{orderId}/cancel', 'cancel')->middleware('can:admin.orders.cancel');
    });

// WhatsApp ordering. The webhook is called by Evolution with the token from WHATSAPP_ORDER_WEBHOOK_TOKEN.
Route::controller(WhatsAppOrderController::class)
    ->prefix('whatsapp-orders')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.orders.index');
        Route::get('templates', 'templates')->middleware('can:admin.orders.index');
        Route::put('templates', 'saveTemplates')->middleware('can:admin.orders.edit');
        Route::get('menu-theme', 'menuTheme')->middleware('can:admin.orders.index');
        Route::put('menu-theme', 'saveMenuTheme')->middleware('can:admin.orders.edit');
        Route::get('payment-settings', 'paymentSettings')->middleware('can:admin.orders.index');
        Route::put('payment-settings', 'paymentSettings')->middleware('can:admin.orders.edit');
        Route::post('{orderId}/confirm-payment', 'confirmPayment')->middleware('can:admin.orders.update_status');
        Route::post('{orderId}/cancel', 'cancelOrder')->middleware('can:admin.orders.cancel');
    });

Route::controller(WhatsAppOrderController::class)
    ->prefix('whatsapp/evolution')
    ->withoutMiddleware('auth')
    ->group(function () {
        Route::post('/webhook/{branchId}', 'evolution')
            ->whereNumber('branchId')
            ->middleware('throttle:120,1');
    });


Route::prefix('online-channels')
    ->controller(\Modules\Order\Http\Controllers\Api\V1\OnlineChannelController::class)
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.orders.index');
        Route::put('{channel}', 'update')->where('channel', '[a-z]+')->middleware('can:admin.settings.edit');
    });

Route::prefix('aggregators')
    ->controller(AggregatorAdminController::class)
    ->group(function () {
        Route::get('events', 'events')->middleware('can:admin.orders.index');
        Route::get('outbox', 'outbox')->middleware('can:admin.orders.index');
        Route::get('item-maps', 'itemMaps')->middleware('can:admin.products.index');
        Route::get('item-maps/workspace', 'itemMapWorkspace')->middleware('can:admin.products.index');
        Route::get('item-maps/unmapped', 'itemMapUnmapped')->middleware('can:admin.products.index');
        Route::put('item-maps/workspace', 'saveItemMapWorkspace')->middleware('can:admin.products.edit');
        Route::post('item-maps', 'saveItemMap')->middleware('can:admin.products.edit');
        Route::delete('item-maps/{id}', 'deleteItemMap')->whereNumber('id')->middleware('can:admin.products.edit');
        Route::post('simulate', 'simulate')->middleware('can:admin.orders.update_status');
    });
Route::post('whatsapp/customers/sync', [\Modules\Order\Http\Controllers\Api\V1\WhatsAppCustomerController::class, 'sync'])
    ->withoutMiddleware('auth')
    ->middleware('throttle:60,1');

Route::prefix('aggregators/settlements')
    ->controller(AggregatorSettlementController::class)
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.daily_finance_closings.index');
        Route::post('/', 'store')->middleware('can:admin.daily_finance_closings.close');
    });
