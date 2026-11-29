<?php

use App\Http\Controllers\Api\PaymentTrackingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Middleware\EnsurePartnerApiToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('payments/verify/{id}', 'PaymentController@verify');
Route::post('paystack/webhook', PaystackWebhookController::class)->name('paystack.webhook');

// Partner API Routes with Bearer token and rate limit (120 req / min)
Route::middleware([EnsurePartnerApiToken::class, 'throttle:120,1'])->group(function () {

    // Track a single payment by reference
    Route::get('/v1/payments/track', [PaymentTrackingController::class, 'show']);

    // List all payments with optional filtering and pagination
    Route::get('/v1/payments', [PaymentController::class, 'index']);
});
