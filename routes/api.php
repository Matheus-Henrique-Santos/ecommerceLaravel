<?php

use App\Http\Controllers\Api\V1\AccessTokenController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

/*
| Public REST API, versioned in the URL. The contract is described in
| docs/openapi.json and a test keeps both in sync.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/auth/tokens', [AccessTokenController::class, 'store'])->name('tokens.store');

    Route::get('/categories', CategoryController::class)->name('categories.index');
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');

    Route::middleware('auth:sanctum')->group(function () {
        Route::delete('/auth/tokens/current', [AccessTokenController::class, 'destroy'])->name('tokens.destroy');
        Route::get('/me', ProfileController::class)->name('me');
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{number}', [OrderController::class, 'show'])->name('orders.show');
    });
});
