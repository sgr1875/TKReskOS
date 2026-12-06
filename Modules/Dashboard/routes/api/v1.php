<?php

use Modules\Dashboard\Enums\DashboardWidget;
use Modules\Dashboard\Http\Controllers\Api\V1\DailyOpsController;
use Modules\Dashboard\Http\Controllers\Api\V1\DashboardController;

$dashboardPermissions = collect(DashboardWidget::cases())
    ->map(fn (DashboardWidget $widget): string => $widget->permission())
    ->unique()
    ->implode('|');

Route::controller(DashboardController::class)
    ->prefix('dashboards')
    ->middleware('permission:'.$dashboardPermissions)
    ->group(function () {
        Route::get('/', 'index');
        Route::get('filters', 'filters');
    });

Route::get('daily-ops/summary', [DailyOpsController::class, 'show'])
    ->middleware('permission:admin.orders.index|admin.daily_finance_closings.index');

Route::get('daily-ops/branches', [DailyOpsController::class, 'branches'])
    ->middleware('permission:admin.orders.index|admin.daily_finance_closings.index');
