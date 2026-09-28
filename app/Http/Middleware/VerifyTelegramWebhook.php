<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyTelegramWebhook
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('services.telegram.webhook_secret');

        // Если секрет не настроен — пропускаем (для разработки)
        if (empty($secret)) {
            return $next($request);
        }

        // Получаем заголовок X-Telegram-Bot-Api-Secret-Token
        $receivedSecret = $request->header('X-Telegram-Bot-Api-Secret-Token');

        // Проверяем, что секрет совпадает
        if ($receivedSecret !== $secret) {
            \Log::warning('Попытка поддельного webhook-запроса', [
                'ip' => $request->ip(),
                'received_secret' => $receivedSecret,
            ]);

            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
