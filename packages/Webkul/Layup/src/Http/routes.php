<?php

use Illuminate\Support\Facades\Route;
use Webkul\Layup\Http\Controllers\LayupController;

Route::middleware('web')->prefix('layup')->group(function () {
    Route::get('redirect', [LayupController::class, 'redirect'])->name('layup.redirect');

    Route::get('return', [LayupController::class, 'return'])->name('layup.return');
});

// Server-to-server webhook from Layup: no session, no CSRF. The secret is part of the URL.
Route::post('layup/webhook/{secret}', [LayupController::class, 'webhook'])->name('layup.webhook');
