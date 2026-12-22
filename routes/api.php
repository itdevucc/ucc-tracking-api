<?php

use App\Http\Controllers\Api\ApiTokenController;
use App\Http\Controllers\Api\HapagLiveCallbackController;
use App\Http\Controllers\Api\HapagLiveEventController;
use App\Http\Controllers\Api\HapagLiveTemperatureController;
use App\Http\Controllers\Api\TrackingController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/auth/tokens', [ApiTokenController::class, 'store'])
    ->middleware('throttle:api-token')
    ->name('api.tokens.store');

Route::post('/v1/hapag-live/callback', HapagLiveCallbackController::class)
    ->name('api.hapag-live.callback');

Route::middleware('auth:sanctum')->group(function () {

    Route::get('/user', fn (Request $request) => $request->user());

    Route::get('/auth/tokens', [ApiTokenController::class, 'index']);

    Route::delete('/auth/token', [ApiTokenController::class, 'destroyCurrent']);

    Route::delete('/auth/tokens', [ApiTokenController::class, 'destroyAll']);

    Route::post('/v1/hapag-live/bookings', [TrackingController::class, 'hapagLiveBookings'])
        ->middleware('ability:tracking:read')
        ->name('api.hapag-live.bookings');

    Route::post('/v1/hapag-live/events', HapagLiveEventController::class)
        ->middleware('ability:tracking:write')
        ->name('api.hapag-live.events');

    Route::get('/v1/tracking/{booking}/temperatures', HapagLiveTemperatureController::class)
        ->middleware('ability:tracking:read')
        ->name('api.tracking.temperatures');

    Route::post('/v1/tracking/batch', [TrackingController::class, 'batch'])
        ->middleware('ability:tracking:read')
        ->name('api.tracking.batch');

    Route::get('/v1/tracking/{booking}', [TrackingController::class, 'show'])
        ->middleware('ability:tracking:read')
        ->name('api.tracking.show');

});
