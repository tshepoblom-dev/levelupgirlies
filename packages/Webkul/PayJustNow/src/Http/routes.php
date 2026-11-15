<?php

use Illuminate\Support\Facades\Route;
use Webkul\PayJustNow\Http\Controllers\PayJustNowController;

Route::middleware('web')->prefix('payjustnow')->group(function () {
    Route::get('redirect', [PayJustNowController::class, 'redirect'])->name('payjustnow.redirect');

    Route::get('return', [PayJustNowController::class, 'return'])->name('payjustnow.return');

    Route::get('cancel', [PayJustNowController::class, 'cancel'])->name('payjustnow.cancel');
});

// Server-to-server status callback from PayJustNow: no session, no CSRF.
Route::post('payjustnow/callback', [PayJustNowController::class, 'callback'])->name('payjustnow.callback');
