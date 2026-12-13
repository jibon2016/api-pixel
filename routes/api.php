<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PixelController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => ['name' => config('app.name'), 'status' => 'ok']);

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('pixels', PixelController::class);
});
