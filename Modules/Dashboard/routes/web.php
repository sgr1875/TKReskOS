<?php

use Illuminate\Support\Facades\Route;

// Standalone day operations page (no sidebar). The page is a static shell; all figures come from the authenticated API.
Route::get('daily-ops', fn () => view()->file(base_path('Modules/Dashboard/resources/views/daily-ops.blade.php')))
    ->name('daily-ops.show');
