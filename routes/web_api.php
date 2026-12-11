<?php

    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Route;
    
    use App\Http\Controllers\Api\{
        AuthController,
        HomeController,
        VehicleController,
        DriverApiController,
        DeliveryController,
        DashboardController,
    };


    // Used only by the admin tracking page (session login). Behind 'auth' so
    // driver locations and delivery details can't be read by anyone who
    // guesses an id.
    Route::middleware('auth')->group(function () {
        Route::controller(DeliveryController::class)->group(function () {
            Route::get('delivery/get-delivery-details','index');
        });

        Route::controller(DriverApiController::class)->group(function () {
            Route::get('driver/position/{driver_id?}','get_driver_current_location');
        });
    });