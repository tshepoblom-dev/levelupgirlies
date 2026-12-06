<?php

use Illuminate\Support\Facades\Route;
use Webkul\PayFlex\Http\Controllers\PayFlexController;

Route::middleware('web')->prefix('payflex')->group(function () {
    Route::get('redirect', [PayFlexController::class, 'redirect'])->name('payflex.redirect');

    Route::get('return', [PayFlexController::class, 'return'])->name('payflex.return');

    Route::get('cancel', [PayFlexController::class, 'cancel'])->name('payflex.cancel');
});

// Server-to-server status callback from PayFlex: no session, no CSRF. The secret segment is checked in the controller.
Route::post('payflex/callback/{secret}', [PayFlexController::class, 'callback'])->name('payflex.callback');
