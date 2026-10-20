<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Проверяет заголовок X-Telegram-Bot-Api-Secret-Token.
 * Секрет задаётся при регистрации вебхука: php artisan telegram:set-webhook
 */
class VerifyTelegramWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.telegram.webhook_secret');

        if ($secret === '') {
            // В проде без секрета вебхук был бы открыт для всех — отказываем
            if (app()->isProduction()) {
                Log::error('TELEGRAM_WEBHOOK_SECRET не задан: вебхук отклонён');

                return response()->json([
                    'success' => false,
                    'message' => 'Вебхук не настроен',
                ], 503);
            }

            return $next($request);
        }

        $receivedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if (! hash_equals($secret, $receivedSecret)) {
            Log::warning('Попытка поддельного webhook-запроса', ['ip' => $request->ip()]);

            return response()->json([
                'success' => false,
                'message' => 'Неверный секрет вебхука',
            ], 401);
        }

        return $next($request);
    }
}
