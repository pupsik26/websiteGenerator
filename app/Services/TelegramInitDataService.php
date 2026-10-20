<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Валидирует initData от Telegram WebApp.
 *
 * @see https://core.telegram.org/bots/webapps#validating-data-received-via-the-mini-app
 */
class TelegramInitDataService
{
    /** Сколько секунд initData считается свежим */
    public const int MAX_AGE = 3600;

    public function __construct(
        private readonly string $botToken,
    ) {}

    /**
     * @return array|null Данные пользователя (поле user) или null, если подпись неверна или данные устарели
     */
    public function validate(string $initData): ?array
    {
        $botToken = trim($this->botToken);

        if ($botToken === '') {
            Log::error('TelegramInitData: не задан TELEGRAM_BOT_TOKEN (services.telegram.bot_token)');

            return null;
        }

        $parsed = [];
        parse_str($initData, $parsed);

        if (! isset($parsed['hash'], $parsed['auth_date']) || ! is_string($parsed['hash'])) {
            return null;
        }

        $authDate = (int) $parsed['auth_date'];

        if ($authDate <= 0 || time() - $authDate > self::MAX_AGE) {
            return null;
        }

        $receivedHash = $parsed['hash'];
        unset($parsed['hash']);

        ksort($parsed);
        $dataCheckString = collect($parsed)
            ->map(fn ($value, $key) => "{$key}={$value}")
            ->implode("\n");

        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $computedHash = hash_hmac('sha256', $dataCheckString, $secretKey);

        if (! hash_equals($computedHash, $receivedHash)) {
            return null;
        }

        $user = isset($parsed['user']) ? json_decode((string) $parsed['user'], true) : null;

        return is_array($user) && ! empty($user['id']) ? $user : null;
    }
}
