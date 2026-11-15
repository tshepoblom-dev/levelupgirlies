<?php

use Illuminate\Support\Facades\Route;
use Webkul\Stitch\Http\Controllers\StitchController;

Route::middleware('web')->prefix('stitch')->group(function () {
    Route::get('redirect', [StitchController::class, 'redirect'])->name('stitch.redirect');

    Route::get('return', [StitchController::class, 'return'])->name('stitch.return');

    Route::get('cancel', [StitchController::class, 'cancel'])->name('stitch.cancel');
});

// Server-to-server webhook (Svix-signed): no session, no CSRF.
Route::post('stitch/webhook', [StitchController::class, 'webhook'])->name('stitch.webhook');
