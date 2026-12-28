<?php

use App\Modules\Order\Controllers\OrderController;
use App\Modules\Order\Controllers\AdminOrderController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Customer Order Routes
|--------------------------------------------------------------------------
*/

Route::prefix('orders')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Direct Order Creation
    |--------------------------------------------------------------------------
    |
    | POST /api/orders
    |
    | Guest and authenticated.
    |
    */

    Route::post(
        '/',
        [OrderController::class, 'store']
    );

    /*
    |--------------------------------------------------------------------------
    | Checkout Conversion
    |--------------------------------------------------------------------------
    |
    | POST /api/orders/from-checkout/{checkoutUuid}
    |
    | Guest and authenticated.
    |
    */

    Route::post(
        '/from-checkout/{checkoutUuid}',
        [OrderController::class, 'storeFromCheckout']
    );

    /*
    |--------------------------------------------------------------------------
    | Authenticated Customer Routes
    |--------------------------------------------------------------------------
    */

    Route::middleware('auth:sanctum')->group(function () {

        Route::get(
            '/',
            [OrderController::class, 'index']
        );

        Route::get(
            '/{uuid}',
            [OrderController::class, 'show']
        );
    });
});

/*
|--------------------------------------------------------------------------
| Admin Order Management Routes
|--------------------------------------------------------------------------
*/

Route::prefix('admin')
    ->middleware([
        'auth:sanctum',
        'role:super_admin,admin',
    ])
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | View Orders
        |--------------------------------------------------------------------------
        */

        Route::middleware('permission:orders.view')->group(function () {

            Route::get(
                '/orders',
                [AdminOrderController::class, 'index']
            );

            Route::get(
                '/orders/{uuid}',
                [AdminOrderController::class, 'show']
            );
        });

        /*
        |--------------------------------------------------------------------------
        | Update Order Status
        |--------------------------------------------------------------------------
        */

        Route::patch(
            '/orders/{uuid}/status',
            [AdminOrderController::class, 'updateStatus']
        )->middleware('permission:orders.update');

        /*
        |--------------------------------------------------------------------------
        | Create Shipment
        |--------------------------------------------------------------------------
        */

        Route::post(
            '/orders/{uuid}/shipments',
            [AdminOrderController::class, 'storeShipment']
        )->middleware('permission:orders.update');

        /*
        |--------------------------------------------------------------------------
        | Add Tracking Event
        |--------------------------------------------------------------------------
        */

        Route::post(
            '/shipments/{uuid}/events',
            [AdminOrderController::class, 'storeShipmentEvent']
        )->middleware('permission:orders.update');
    });