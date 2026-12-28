
<?php

use App\Modules\Checkout\Controllers\CheckoutController;
use Illuminate\Support\Facades\Route;

Route::prefix('checkout')->group(function () {

    // Create checkout: registered customer OR guest customer
    Route::post('/', [
        CheckoutController::class,
        'store'
    ]);

    // Authenticated customer routes
    Route::middleware('auth:sanctum')->group(function () {

        Route::get('/', [
            CheckoutController::class,
            'index'
        ]);

        Route::get('/{uuid}', [
            CheckoutController::class,
            'show'
        ]);

    });

});
