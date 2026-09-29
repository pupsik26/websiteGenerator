<?php

namespace App\Providers;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Providers\YandexGptProvider;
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
    }

    public function boot(): void
    {
        //
    }
}
