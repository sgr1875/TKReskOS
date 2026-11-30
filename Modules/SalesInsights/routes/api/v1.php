<?php

use Illuminate\Support\Facades\Route;
use Modules\SalesInsights\Http\Controllers\Api\V1\SalesInsightsController;

Route::controller(SalesInsightsController::class)->prefix('sales-insights')->group(function () {
    Route::get('overview', 'overview')->middleware('can:admin.sales_insights.index');
    Route::get('products', 'products')->middleware('can:admin.sales_insights.index');
    Route::get('stock', 'stock')->middleware('can:admin.sales_insights.index');
});
