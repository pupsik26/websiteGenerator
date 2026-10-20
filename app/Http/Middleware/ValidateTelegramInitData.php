<?php

namespace App\Http\Middleware;

use App\Services\TelegramInitDataService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Проверяет подпись initData из Telegram Mini App.
 *
 * Проверенный пользователь кладётся в $request->attributes['telegram_user'] и
 * НЕ смешивается с данными тела запроса: всё, что прислал клиент, считается
 * недоверенным, а ID пользователя берётся только из подписанного initData.
 */
class ValidateTelegramInitData
{
    public const ATTRIBUTE = 'telegram_user';

    public function __construct(
        private readonly TelegramInitDataService $initDataService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $initData = $request->header('X-Telegram-Init-Data') ?? $request->input('init_data');

        if (! is_string($initData) || $initData === '') {
            return $this->unauthorized();
        }

        $telegramUser = $this->initDataService->validate($initData);

        if (! is_array($telegramUser) || empty($telegramUser['id'])) {
            return $this->unauthorized();
        }

        $request->attributes->set(self::ATTRIBUTE, $telegramUser);

        return $next($request);
    }

    private function unauthorized(): Response
    {
        return response()->json([
            'success' => false,
            'message' => 'Невалидная или отсутствующая подпись initData',
        ], 401);
    }
}
