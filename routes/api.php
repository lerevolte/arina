<?php

use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\TelegramController;
use App\Http\Controllers\Api\Bitrix24Controller;
use Illuminate\Support\Facades\Route;

// Публичный API для чат-виджетов и интеграций
Route::prefix('chat/{botUuid}')->group(function () {
    Route::post('/start', [ChatController::class, 'start']);
    Route::post('/message', [ChatController::class, 'message']);
    Route::get('/history', [ChatController::class, 'history']);
    Route::get('/poll', [ChatController::class, 'poll']);
});


// Telegram webhook
Route::post('/telegram/webhook/{channelId}', [TelegramController::class, 'webhook']);
Route::post('/telegram/test', function () {
    \Illuminate\Support\Facades\Log::info('Telegram test hit', request()->all());
    return response()->json(['ok' => true]);
});
