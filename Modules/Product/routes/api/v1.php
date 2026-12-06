<?php

use Modules\Product\Http\Controllers\Api\V1\CuisineController;
use Modules\Product\Http\Controllers\Api\V1\ProductController;
use Modules\Product\Http\Controllers\Api\V1\PublicCafeMenuController;

// Public cafe menu for thayar.in (no login, read-only).
Route::controller(PublicCafeMenuController::class)
    ->prefix('public/cafe-menu')
    ->withoutMiddleware('auth')
    ->middleware('throttle:120,1')
    ->group(function () {
        Route::get('/', 'index');
    });

Route::controller(ProductController::class)
    ->prefix('products')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.products.index');
        Route::get('/{id}', 'show')->middleware('permission:admin.products.show|admin.products.edit');
        Route::post('/', 'store')->middleware('can:admin.products.create');
        Route::put('/{id}', 'update')->middleware('can:admin.products.edit');
        Route::delete('/{ids}', 'destroy')->middleware('can:admin.products.destroy');
        Route::get('/form/meta', 'getFormMeta')->middleware('permission:admin.products.edit|admin.products.create');
    });

Route::controller(CuisineController::class)
    ->prefix('cuisines')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.products.index');
        Route::post('/', 'store')->middleware('can:admin.products.edit');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('can:admin.products.edit');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->middleware('can:admin.products.edit');
    });

Route::put('products/{productId}/cuisines', [CuisineController::class, 'syncProduct'])
    ->whereNumber('productId')
    ->middleware('can:admin.products.edit');
