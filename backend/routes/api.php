<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\StoreController;
use App\Http\Middleware\FlushStoreCache;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->group(function () {
    // no-cache + etag: browser selalu bertanya, tetapi menu yang belum berubah dijawab 304 tanpa isi.
    Route::get('store', StoreController::class)->middleware('cache.headers:no_cache;etag');
    Route::get('order-guard', [OrderController::class, 'guard']);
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
    Route::get('login', [Admin\AuthController::class, 'options'])->middleware('throttle:120,1');
    Route::post('login/google', [Admin\AuthController::class, 'google'])->middleware('throttle:20,1,google');
    Route::post('login', [Admin\AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', FlushStoreCache::class])->group(function () {
        Route::get('me', [Admin\AuthController::class, 'me']);
        Route::post('logout', [Admin\AuthController::class, 'logout']);
        Route::put('password', [Admin\UserController::class, 'changeOwnPassword'])->middleware('throttle:10,1,password');

        Route::get('orders', [Admin\OrderController::class, 'index']);
        Route::post('orders/{id}/status', [Admin\OrderController::class, 'updateStatus'])->whereNumber('id');
        Route::post('orders/{id}/notified', [Admin\OrderController::class, 'markNotified'])->whereNumber('id');
        Route::post('payments/{id}/resolve', [Admin\OrderController::class, 'resolvePayment'])->whereNumber('id');
        Route::get('catalog', [Admin\CatalogController::class, 'index']);
        Route::patch('products/{product}/stock', [Admin\ProductController::class, 'stock']);

        Route::middleware('can:manage')->group(function () {
            Route::get('history', Admin\HistoryController::class);

            Route::apiResource('products', Admin\ProductController::class)->only(['store', 'update', 'destroy']);
            Route::apiResource('option-groups', Admin\OptionGroupController::class)->only(['store', 'update', 'destroy'])
                ->parameters(['option-groups' => 'group']);
            Route::put('reorder/{type}', [Admin\CatalogController::class, 'reorder']);

            Route::get('settings', [Admin\SettingsController::class, 'show']);
            Route::put('settings', [Admin\SettingsController::class, 'update']);
            Route::put('settings/qris', [Admin\SettingsController::class, 'updateQris'])->middleware('throttle:10,1,qris');

            Route::apiResource('users', Admin\UserController::class)->only(['index', 'store', 'update']);

            Route::whereIn('type', ['categories', 'subcategories', 'couriers'])->whereNumber('id')->group(function () {
                Route::post('{type}', [Admin\MasterController::class, 'store']);
                Route::put('{type}/{id}', [Admin\MasterController::class, 'update']);
                Route::delete('{type}/{id}', [Admin\MasterController::class, 'destroy']);
            });
        });
    });
});
