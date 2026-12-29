<?php

use Illuminate\Support\Facades\Route;
use Modules\Messenger\Http\Controllers\MessengerWebhookController;
use Modules\Messenger\Http\Middleware\VerifyMetaSignature;

/*
 * Routes here get the "/api" prefix and the "api" middleware.
 */
Route::prefix('messenger')->name('messenger.')->group(function () {
    Route::get('webhook', [MessengerWebhookController::class, 'verify'])->name('webhook.verify');
    Route::post('webhook', [MessengerWebhookController::class, 'receive'])
        ->middleware(VerifyMetaSignature::class)
        ->name('webhook.receive');
});
