<?php

use App\Http\Controllers\ia\WhatsappWebhookController;
use App\Http\Middleware\VerifyWhatsappBridgeToken;
use Illuminate\Support\Facades\Route;

// Llamadas internas del puente de WhatsApp (whatsapp-bridge/). Solo con su token.
Route::prefix('whatsapp')
    ->name('whatsapp.puente.')
    ->middleware(VerifyWhatsappBridgeToken::class)
    ->group(function () {
        Route::post('entrante', [WhatsappWebhookController::class, 'incoming'])->middleware('throttle:whatsapp')->name('entrante');
        Route::post('evento', [WhatsappWebhookController::class, 'event'])->middleware('throttle:240,1')->name('evento');
        Route::post('ajustes', [WhatsappWebhookController::class, 'settings'])->middleware('throttle:240,1')->name('ajustes');
    });
