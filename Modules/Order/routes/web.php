<?php

use Modules\Order\Http\Controllers\Kiosk\KioskController;

Route::controller(KioskController::class)
    ->prefix('kiosk')
    ->name('kiosk.')
    ->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('menu', 'menu')->name('menu');
        Route::get('refresh-token', 'refreshToken')->name('refresh_token');
        Route::post('unlock', 'unlock')->name('unlock');
        Route::post('lock', 'lock')->name('lock');
        Route::post('quote', 'quote')->name('quote');
        Route::post('order', 'order')->name('order');
    });
