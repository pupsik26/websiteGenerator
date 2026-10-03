<?php

use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhook/telegram', [TelegramWebhookController::class, 'handle'])
    ->middleware('telegram.webhook', 'throttle:create-project');

Route::post('/projects', [ProjectController::class, 'store'])
    ->middleware('telegram.initdata');
