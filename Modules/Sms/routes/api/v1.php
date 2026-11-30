<?php

use Illuminate\Support\Facades\Route;
use Modules\Sms\Http\Controllers\Api\V1\EvolutionController;

Route::controller(EvolutionController::class)
    ->prefix('evolution')
    ->group(function () {
        Route::get('/', 'overview')->middleware('can:admin.services.index');
        Route::put('/settings', 'saveSettings')->middleware('can:admin.services.edit');
        Route::post('/branches/{id}/instance', 'createInstance')->whereNumber('id')->middleware('can:admin.services.edit');
        Route::get('/branches/{id}/connect', 'connect')->whereNumber('id')->middleware('can:admin.services.index');
        Route::get('/branches/{id}/status', 'status')->whereNumber('id')->middleware('can:admin.services.index');
        Route::post('/branches/{id}/logout', 'logout')->whereNumber('id')->middleware('can:admin.services.edit');
        Route::post('/branches/{id}/test', 'test')->whereNumber('id')->middleware('can:admin.services.edit');
    });
