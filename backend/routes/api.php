<?php

use App\Http\Controllers\Api\DemoController;
use App\Http\Controllers\Api\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:api')->group(function () {
    Route::get('demo/scenarios', [DemoController::class, 'scenarios']);
    Route::post('demo/reset', [DemoController::class, 'reset'])->middleware('throttle:demo-reset');

    Route::prefix('orders/{token}')->where(['token' => '[A-Za-z0-9]{32}'])->group(function () {
        Route::get('/', [OrderController::class, 'show']);
        Route::get('invoice.pdf', [OrderController::class, 'invoice']);
        Route::post('items/{itemId}/decision', [OrderController::class, 'decision'])->whereNumber('itemId');
        Route::post('confirm', [OrderController::class, 'confirm']);
    });
});
