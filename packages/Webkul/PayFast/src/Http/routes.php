<?php

use Illuminate\Support\Facades\Route;
use Webkul\PayFast\Http\Controllers\PayFastController;

Route::middleware('web')->prefix('payfast')->group(function () {
    Route::get('redirect', [PayFastController::class, 'redirect'])->name('payfast.redirect');

    Route::get('return', [PayFastController::class, 'return'])->name('payfast.return');

    Route::get('cancel', [PayFastController::class, 'cancel'])->name('payfast.cancel');
});

// Server-to-server ITN from PayFast: no session, no CSRF.
Route::post('payfast/notify', [PayFastController::class, 'notify'])->name('payfast.notify');
