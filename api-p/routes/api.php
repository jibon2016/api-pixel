<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommandController;
use App\Http\Controllers\Api\PixelController;
use App\Http\Middleware\VerifyCommandToken;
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

// GET, so they can be opened in a browser on hosting without a terminal.
Route::get('commands/{name}', CommandController::class)->middleware(VerifyCommandToken::class);
