<?php

use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

// Все запросы приходят с IP Telegram, поэтому лимит по IP здесь не ставим —
// подлинность проверяет секретный заголовок (telegram.webhook)
Route::post('/webhook/telegram', [TelegramWebhookController::class, 'handle'])
    ->middleware('telegram.webhook');

// Порядок важен: сначала проверяем initData, потом лимит по ID пользователя Telegram
Route::post('/projects', [ProjectController::class, 'store'])
    ->middleware(['telegram.initdata', 'throttle:create-project']);
