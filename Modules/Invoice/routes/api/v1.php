<?php

use Modules\Invoice\Http\Controllers\Api\V1\InvoiceController;
use Modules\Invoice\Http\Controllers\Api\V1\InvoiceTemplateController;

Route::controller(InvoiceController::class)
    ->prefix('invoices')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.invoices.index');
        Route::get('/{reference}/show', 'show')->middleware('can:admin.invoices.show');
    });

Route::controller(InvoiceTemplateController::class)
    ->prefix('invoice-templates')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.invoice-templates.index');
        Route::post('/', 'store')->middleware('can:admin.invoice-templates.create');
        Route::get('/{id}', 'show')->whereNumber('id')->middleware('can:admin.invoice-templates.index');
        Route::put('/{id}', 'update')->whereNumber('id')->middleware('can:admin.invoice-templates.edit');
        Route::post('/{id}/duplicate', 'duplicate')->whereNumber('id')->middleware('can:admin.invoice-templates.create');
        Route::post('/{id}/default', 'setDefault')->whereNumber('id')->middleware('can:admin.invoice-templates.edit');
        Route::get('/{id}/preview', 'preview')->whereNumber('id')->middleware('can:admin.invoice-templates.index');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->middleware('can:admin.invoice-templates.destroy');
    });
