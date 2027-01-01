<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->group(function () {
    Route::get('store', StoreController::class);
    Route::get('orders/{order:token}', [OrderController::class, 'show']);
});

Route::middleware('throttle:20,1,orders')->group(function () {
    Route::post('orders', [OrderController::class, 'store']);
    Route::post('orders/{order:token}/claim-paid', [OrderController::class, 'claimPaid']);
    Route::post('orders/{order:token}/cancel', [OrderController::class, 'cancel']);
    Route::post('orders/{order:token}/courier', [OrderController::class, 'courier']);
});

Route::post('payments/webhook', PaymentWebhookController::class);

Route::prefix('admin')->group(function () {
    Route::post('login', [Admin\AuthController::class, 'login'])->middleware('throttle:5,1,login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [Admin\AuthController::class, 'logout']);
        Route::get('orders', [Admin\OrderController::class, 'index']);
        Route::post('orders/{id}/status', [Admin\OrderController::class, 'updateStatus'])->whereNumber('id');
        Route::post('payments/{id}/resolve', [Admin\OrderController::class, 'resolvePayment'])->whereNumber('id');
        Route::patch('products/{product}', [Admin\ProductController::class, 'update']);
    });
});
