<?php

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/checkout', [CheckoutController::class, 'store']);
Route::post('/webhook/payment', PaymentWebhookController::class);
Route::get('/orders/{order_id}', [OrderController::class, 'show'])
    ->whereNumber('order_id');
