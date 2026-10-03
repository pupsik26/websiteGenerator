<?php

namespace App\Providers;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Providers\YandexGptProvider;
use App\Services\TelegramInitDataService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Telegram\Bot\Api;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Telegram API
        $this->app->singleton(Api::class, function ($app) {
            return new Api(config('telegram.bot_token'));
        });

        // AI Provider (YandexGPT)
        $this->app->singleton(AiProviderInterface::class, function ($app) {
            return new YandexGptProvider(
                keyFilePath: config('services.yandex.key_file_path'),
                folderId: config('services.yandex.folder_id'),
                model: config('services.yandex.model', 'yandexgpt-lite'),
                timeout: config('services.yandex.timeout', 60),
            );
        });

        // Регистрируем сервис валидации initData как singleton
        $this->app->singleton(TelegramInitDataService::class);
    }

    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('create-project', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });

        $appUrl = config('app.url', '');

        if (str_starts_with($appUrl, 'https://') || str_contains($appUrl, 'ngrok')) {
            URL::forceScheme('https');
        }
    }
}
