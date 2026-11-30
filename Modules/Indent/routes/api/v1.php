<?php

use Illuminate\Support\Facades\Route;
use Modules\Indent\Http\Controllers\Api\V1\IndentController;
use Modules\Indent\Http\Controllers\Api\V1\IndentMasterController;
use Modules\Indent\Http\Controllers\Api\V1\IndentStoreController;
use Modules\Indent\Http\Controllers\Api\V1\IndentTemplateController;

Route::controller(IndentController::class)
    ->prefix('indents')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.indents.index');
        Route::get('/form/meta', 'meta')->middleware('can:admin.indents.create');
        Route::post('/', 'store')->middleware('can:admin.indents.create');
        Route::get('/report', 'report')->middleware('can:admin.indents.index');
        Route::get('/report/day', 'reportDay')->middleware('can:admin.indents.index');
        Route::get('/report/day/export', 'reportDayExport')->middleware('can:admin.indents.index');
        Route::get('/{id}', 'show')->whereNumber('id')->middleware('can:admin.indents.show');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('can:admin.indents.edit');
        Route::post('/{id}/submit', 'submit')->whereNumber('id')->middleware('can:admin.indents.edit');
        Route::post('/{id}/withdraw', 'withdraw')->whereNumber('id')->middleware('can:admin.indents.edit');
        Route::post('/{id}/decision', 'decide')->whereNumber('id');
        // Each level's permission is checked by the service, against the chain saved in Settings > Indent.
    });

Route::controller(IndentStoreController::class)
    ->group(function () {
        Route::get('indent-store/queue', 'queue')->middleware('can:admin.indent_store.index');
        Route::get('indent-store/shortages', 'shortages')->middleware('can:admin.indent_store.index');
        Route::post('indents/{id}/issue', 'issue')->whereNumber('id')->middleware('can:admin.indent_store.prepare');
        Route::post('indents/{id}/close-short', 'closeShort')->whereNumber('id')->middleware('can:admin.indent_store.close');
        Route::post('indents/{id}/receive', 'receive')->whereNumber('id')->middleware('can:admin.indents.receive');
        Route::post('indents/{id}/return', 'returnUnused')->whereNumber('id')->middleware('can:admin.indents.receive');
    });

Route::controller(IndentTemplateController::class)
    ->prefix('indent-templates')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.indent_templates.index');
        Route::post('/', 'store')->middleware('can:admin.indent_templates.create');
        Route::get('/{id}', 'show')->whereNumber('id')->middleware('can:admin.indent_templates.show');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('can:admin.indent_templates.edit');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->middleware('can:admin.indent_templates.destroy');
    });

Route::controller(IndentMasterController::class)
    ->prefix('indent-masters/department-members')
    ->group(function () {
        Route::get('/', 'members')->middleware('can:admin.indent_masters.index');
        Route::post('/', 'attachMember')->middleware('can:admin.indent_masters.create');
        Route::delete('/{id}', 'detachMember')->whereNumber('id')->middleware('can:admin.indent_masters.destroy');
    });

Route::controller(IndentMasterController::class)
    ->prefix('indent-masters/{type}')
    ->where(['type' => 'departments|cost-centres|stock-locations'])
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.indent_masters.index');
        Route::post('/', 'store')->middleware('can:admin.indent_masters.create');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('can:admin.indent_masters.edit');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->middleware('can:admin.indent_masters.destroy');
    });
