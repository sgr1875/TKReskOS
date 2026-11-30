<?php

use Modules\Report\Http\Controllers\Api\V1\ReportController;

Route::controller(ReportController::class)
    ->prefix('reports/{report}')
    ->middleware('can:admin.reports.index')
    ->group(function () {
        Route::get('/', 'index');
        Route::get('/export/{method}', 'export');
    });

Route::post('staff-assistant/ask', [\Modules\Report\Http\Controllers\Api\V1\StaffAssistantController::class, 'ask']);
Route::post('assistant/chat', [\Modules\Report\Http\Controllers\Api\V1\StaffAssistantController::class, 'chat']);
