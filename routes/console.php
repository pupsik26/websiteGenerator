<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\URL;
use Telegram\Bot\Api;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('telegram:set-webhook', function (Api $telegram) {
    // Вебхук указывает на шлюз (TELEGRAM_WEBHOOK_BASE_URL), а если он не задан — на APP_URL
    $baseUrl = (string) (config('services.telegram.webhook_base_url') ?: config('app.url'));
    $url = rtrim($baseUrl, '/').'/api/webhook/telegram';
    $secret = (string) config('services.telegram.webhook_secret');

    if (! str_starts_with($url, 'https://')) {
        $this->error("Telegram принимает только HTTPS. Проверьте TELEGRAM_WEBHOOK_BASE_URL или APP_URL: {$url}");

        return 1;
    }

    if ($secret === '') {
        $this->error('Задайте TELEGRAM_WEBHOOK_SECRET в .env (A-Z, a-z, 0-9, _ и -, до 256 символов).');

        return 1;
    }

    $telegram->setWebhook([
        'url' => $url,
        'secret_token' => $secret,
        // message — /start и successful_payment, pre_checkout_query — подтверждение оплаты Stars
        'allowed_updates' => ['message', 'pre_checkout_query'],
    ]);

    $this->info("Вебхук установлен: {$url}");

    return 0;
})->purpose('Зарегистрировать вебхук бота с секретным токеном');

/*
 * Локальная разработка через ngrok: берёт текущий публичный адрес из API агента ngrok,
 * записывает его в APP_URL (.env), перерегистрирует вебхук и перезапускает воркер очереди,
 * чтобы ссылки в сообщениях бота вели на новый адрес.
 *
 *   docker compose exec php php artisan ngrok:sync
 */
Artisan::command('ngrok:sync {--api= : Адрес API агента ngrok, по умолчанию NGROK_API_URL}', function () {
    if (app()->isProduction()) {
        $this->error('ngrok:sync предназначена только для локальной разработки.');

        return 1;
    }

    $api = rtrim((string) ($this->option('api') ?: config('services.ngrok.api_url')), '/');

    try {
        // proxy => '' — не отправлять запрос к локальному ngrok через HTTP_PROXY
        $tunnels = Http::withOptions(['proxy' => ''])
            ->timeout(3)
            ->get("{$api}/api/tunnels")
            ->throw()
            ->json('tunnels', []);
    } catch (Throwable $e) {
        $this->error("Не удалось получить туннели из {$api}/api/tunnels: {$e->getMessage()}");
        $this->line('Проверьте, что ngrok запущен, и NGROK_API_URL в .env (из Docker: http://host.docker.internal:4040).');

        return 1;
    }

    $url = collect($tunnels)
        ->pluck('public_url')
        ->first(fn ($u) => is_string($u) && str_starts_with($u, 'https://'));

    if (! $url) {
        $this->error('У ngrok нет активного HTTPS-туннеля. Запустите: ngrok http 80');

        return 1;
    }

    $envPath = base_path('.env');
    $env = (string) file_get_contents($envPath);
    $line = "APP_URL={$url}";

    $env = preg_match('/^APP_URL=.*$/m', $env)
        ? preg_replace('/^APP_URL=.*$/m', $line, $env)
        : rtrim($env)."\n{$line}\n";

    file_put_contents($envPath, $env);
    $this->info("APP_URL = {$url}");

    // Новый адрес — и в текущем процессе, и для остальных после сброса кеша конфигурации
    $this->callSilently('config:clear');
    config(['app.url' => $url]);
    URL::forceRootUrl($url);

    if ((string) config('services.telegram.webhook_secret') !== '') {
        $this->call('telegram:set-webhook');
    } else {
        $this->warn('TELEGRAM_WEBHOOK_SECRET не задан — вебхук не перерегистрирован.');
    }

    // Воркер очереди читает конфиг один раз при старте — перезапускаем его
    $this->callSilently('queue:restart');
    $this->info('Воркер очереди перезапущен. Готово.');

    return 0;
})->purpose('Подставить текущий адрес ngrok в APP_URL и перерегистрировать вебхук');

// Ежедневная сводка владельцу. Нужен запущенный `php artisan schedule:work` (сервис scheduler в docker-compose.prod.yml)
Schedule::command('stats:daily-report')
    ->dailyAt((string) config('stats.daily_report_time'))
    ->timezone((string) config('stats.timezone'))
    ->withoutOverlapping();

// Ежедневно переводит подписки, у которых закончился льготный период, в статус expired
Schedule::command('subscriptions:expire')
    ->dailyAt('03:00')
    ->timezone((string) config('stats.timezone'))
    ->withoutOverlapping();
