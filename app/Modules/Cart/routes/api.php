<?php

use App\Modules\Cart\Controllers\CartController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Cart Module API Routes
|--------------------------------------------------------------------------
|
| Supports authenticated and guest carts.
|
*/

Route::prefix('cart')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Get Current Cart
        |--------------------------------------------------------------------------
        */

        Route::get('/', [
            CartController::class,
            'index',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Add Cart Item
        |--------------------------------------------------------------------------
        */

        Route::post('/items', [
            CartController::class,
            'store',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Merge Guest Cart Into Authenticated Cart
        |--------------------------------------------------------------------------
        */

        Route::post('/merge', [
            CartController::class,
            'merge',
        ])->middleware('auth:sanctum');

        /*
        |--------------------------------------------------------------------------
        | Update Cart Item
        |--------------------------------------------------------------------------
        */

        Route::put('/items/{item}', [
            CartController::class,
            'update',
        ]);

        Route::patch('/items/{item}', [
            CartController::class,
            'update',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Remove Cart Item
        |--------------------------------------------------------------------------
        */

        Route::delete('/items/{item}', [
            CartController::class,
            'destroy',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Clear Cart
        |--------------------------------------------------------------------------
        */

        Route::delete('/', [
            CartController::class,
            'clear',
        ]);
    });
