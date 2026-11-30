<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\OutletController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login');

    // outlet.access: user non-admin hanya bisa menyentuh data gerainya sendiri.
    Route::middleware(['auth:sanctum', 'outlet.access'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::apiResource('outlets', OutletController::class)->except('destroy');
        Route::apiResource('users', UserController::class)->except('destroy');
    });
});
