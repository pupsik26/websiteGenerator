<?php

use App\Http\Controllers\BillingController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\MiniAppController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SiteLeadController;
use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

// Заявка с публичного сайта. Без сессии и cookie, поэтому CSRF-токена нет: защита — лимит по IP и по сайту,
// honeypot и валидация. IP и User-Agent не сохраняются (IP живёт только в ключе лимитера)
Route::post('/sites/{slug}/lead', [SiteLeadController::class, 'store'])
    ->middleware('throttle:site-lead')
    ->name('site.lead');

// Все запросы приходят с IP Telegram, поэтому лимит по IP здесь не ставим —
// подлинность проверяет секретный заголовок (telegram.webhook)
Route::post('/webhook/telegram', [TelegramWebhookController::class, 'handle'])
    ->middleware('telegram.webhook');

// Порядок важен: сначала проверяем initData, потом лимит по ID пользователя Telegram
Route::post('/projects', [ProjectController::class, 'store'])
    ->middleware(['telegram.initdata', 'throttle:create-project']);

// Настройки формы по уровню пользователя (поля, темы, лимиты фото)
Route::get('/form-settings', [MiniAppController::class, 'formSettings'])
    ->middleware('telegram.initdata');

// Профиль: уровень, лимиты и сайты пользователя
Route::get('/profile', [ProfileController::class, 'show'])
    ->middleware('telegram.initdata');

// Повтор, смена уровня и улучшение сайта: сначала initData, потом лимит по ID пользователя Telegram
Route::post('/projects/{project}/regenerate', [ProjectController::class, 'regenerate'])
    ->middleware(['telegram.initdata', 'throttle:project-action']);
Route::post('/projects/{project}/tier', [ProjectController::class, 'changeTier'])
    ->middleware(['telegram.initdata', 'throttle:project-action']);
Route::post('/projects/{project}/upgrade', [ProjectController::class, 'upgrade'])
    ->middleware(['telegram.initdata', 'throttle:project-action']);

// Смена стиля сайта на Pro (без перегенерации): сначала initData, потом лимит по ID пользователя Telegram
Route::post('/projects/{project}/design-preset', [ProjectController::class, 'changeDesignPreset'])
    ->middleware(['telegram.initdata', 'throttle:project-action']);

// Обратная связь о сервисе из Mini App: сначала initData, потом лимит по ID пользователя Telegram
Route::post('/feedback', [FeedbackController::class, 'store'])
    ->middleware(['telegram.initdata', 'throttle:feedback']);

// Счёт на покупку уровня: сначала initData, потом лимит по ID пользователя Telegram
Route::post('/billing/invoice', [BillingController::class, 'invoice'])
    ->middleware(['telegram.initdata', 'throttle:billing-invoice']);
