<?php

namespace App\Providers;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Providers\QwenProvider;
use App\Ai\Providers\YandexGptProvider;
use App\Http\Middleware\ValidateTelegramInitData;
use App\Services\DesignPresetService;
use App\Services\Payments\PaymentProviderInterface;
use App\Services\Payments\StarsPaymentProvider;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Telegram\Bot\Api;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Telegram API
        $this->app->singleton(Api::class, function () {
            return new Api(config('services.telegram.bot_token'));
        });

        // Провайдер ИИ выбирается в .env: AI_PROVIDER=yandex|qwen
        $this->app->singleton(AiProviderInterface::class, function () {
            return match (config('services.ai.provider', 'yandex')) {
                'qwen' => new QwenProvider(
                    apiKey: (string) config('services.qwen.api_key'),
                ),
                default => new YandexGptProvider(
                    keyFilePath: (string) config('services.yandex.key_file_path'),
                    folderId: (string) config('services.yandex.folder_id'),
                ),
            };
        });

        // Провайдер оплаты выбирается в .env: BILLING_PROVIDER=stars (позже yookassa)
        $this->app->bind(PaymentProviderInterface::class, function ($app) {
            return match (config('billing.provider', 'stars')) {
                default => new StarsPaymentProvider($app->make(TelegramService::class)),
            };
        });

        $this->app->singleton(TelegramInitDataService::class, function () {
            return new TelegramInitDataService((string) config('services.telegram.bot_token'));
        });

        // Дизайн-пресеты тарифа Pro
        $this->app->singleton(DesignPresetService::class, function () {
            return new DesignPresetService((array) config('design_presets', []));
        });
    }

    public function boot(): void
    {
        // Окончательно упавшая задача (после всех повторов) — алерт владельцу в Telegram
        Queue::failing(function (JobFailed $event): void {
            app(TelegramService::class)->sendAdminAlert(sprintf(
                '⚠️ Упала задача %s
Очередь: %s
%s',
                $event->job->resolveName(),
                $event->job->getQueue(),
                TelegramService::maskToken($event->exception->getMessage()),
            ));
        });

        // Каждый проект — платный запрос к YandexGPT, поэтому лимит по пользователю Telegram:
        // 3 в минуту и 20 в сутки. Middleware telegram.initdata стоит раньше throttle.
        // Заявки с публичных сайтов: мало с одного IP и ограниченный поток на один сайт
        RateLimiter::for('site-lead', function (Request $request) {
            return [
                Limit::perMinute(2)->by('ip:'.$request->ip()),
                Limit::perDay(10)->by('ip:'.$request->ip()),
                Limit::perHour(30)->by('site:'.$request->route('slug')),
            ];
        });

        RateLimiter::for('create-project', function (Request $request) {
            $telegramUserId = $request->attributes->get(ValidateTelegramInitData::ATTRIBUTE)['id'] ?? null;
            $key = $telegramUserId ? 'tg:'.$telegramUserId : 'ip:'.$request->ip();

            return [
                Limit::perMinute(3)->by($key),
                Limit::perDay(20)->by($key),
            ];
        });

        // Повтор и улучшение тоже запускают платную генерацию (дополнительно ограничены лимитом сайта)
        RateLimiter::for('project-action', function (Request $request) {
            $telegramUserId = $request->attributes->get(ValidateTelegramInitData::ATTRIBUTE)['id'] ?? null;
            $key = $telegramUserId ? 'tg:'.$telegramUserId : 'ip:'.$request->ip();

            return [
                Limit::perMinute(5)->by($key),
                Limit::perDay(30)->by($key),
            ];
        });

        // Обратная связь уходит владельцу в Telegram: немного сообщений с одного пользователя
        RateLimiter::for('feedback', function (Request $request) {
            $telegramUserId = $request->attributes->get(ValidateTelegramInitData::ATTRIBUTE)['id'] ?? null;
            $key = $telegramUserId ? 'tg:'.$telegramUserId : 'ip:'.$request->ip();

            return [
                Limit::perMinute(2)->by($key),
                Limit::perDay(10)->by($key),
            ];
        });

        // Счёт создаёт запрос к Telegram API, поэтому лимит по пользователю
        RateLimiter::for('billing-invoice', function (Request $request) {
            $telegramUserId = $request->attributes->get(ValidateTelegramInitData::ATTRIBUTE)['id'] ?? null;
            $key = $telegramUserId ? 'tg:'.$telegramUserId : 'ip:'.$request->ip();

            return [
                Limit::perMinute(5)->by($key),
                Limit::perDay(50)->by($key),
            ];
        });

        $appUrl = (string) config('app.url', '');

        if (str_starts_with($appUrl, 'https://') || str_contains($appUrl, 'ngrok')) {
            URL::forceScheme('https');
        }
    }
}
