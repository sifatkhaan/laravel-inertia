<?php

use App\Http\Controllers\SslCommerzController;
use Illuminate\Support\Facades\Route;

/*
 * Requests that come from the payment company (step 6.2), not from our own pages. Loaded without the "web" group on
 * purpose: no session, no cookies, no form token. See SslCommerzController for why that is safe.
 */
Route::prefix('payments/sslcommerz')->name('gateway.sslcommerz.')->controller(SslCommerzController::class)->group(function () {
    Route::match(['get', 'post'], '/{result}', 'back')->whereIn('result', ['success', 'fail', 'cancel'])->middleware('throttle:60,1,gateway-back')->name('back');
    Route::post('/message', 'message')->middleware('throttle:300,1,gateway-message')->name('message');
});
