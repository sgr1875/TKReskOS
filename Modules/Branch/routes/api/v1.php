<?php

use Modules\Branch\Http\Controllers\Api\V1\BranchController;
use Modules\Branch\Http\Controllers\Api\V1\BranchGeocodeController;
use Modules\Branch\Http\Controllers\Api\V1\BranchPincodeController;

Route::get('branches/geocode', [BranchGeocodeController::class, 'show'])
    ->middleware('permission:admin.branches.create|admin.branches.edit');

Route::get('branches/pincode/{pincode}', [BranchPincodeController::class, 'show'])
    ->where('pincode', '[0-9]{6}')
    ->middleware('permission:admin.branches.create|admin.branches.edit');

Route::controller(BranchController::class)
    ->prefix('branches')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.branches.index');
        Route::get('/form/meta', 'getFormMeta')->middleware('permission:admin.branches.edit|admin.branches.create');
        Route::get('/{id}', 'show')->middleware('permission:admin.branches.show|admin.branches.edit');
        Route::post('/', 'store')->middleware('can:admin.branches.create');
        Route::put('/{id}', 'update')->middleware('can:admin.branches.edit');
        Route::delete('/{ids}', 'destroy')->middleware('can:admin.branches.destroy');
    });
