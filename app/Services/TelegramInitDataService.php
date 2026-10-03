<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class TelegramInitDataService
{
    /**
     * Валидирует initData от Telegram WebApp.
     *
     * @see https://core.telegram.org/bots/webapps#validating-data-received-via-the-mini-app
     */
    public function validate(string $initData): ?array
    {
        $parsed = [];
        parse_str($initData, $parsed);

        if (!isset($parsed['hash'], $parsed['auth_date'])) {
            return null;
        }

        if (time() - (int) $parsed['auth_date'] > 86400) {
            return null;
        }

        $receivedHash = $parsed['hash'];
        unset($parsed['hash']);

        ksort($parsed);
        $dataCheckString = collect($parsed)
            ->map(fn ($value, $key) => "{$key}={$value}")
            ->implode("\n");

        $botToken = trim(env('TELEGRAM_BOT_TOKEN'));

        if (empty($botToken)) {
            Log::error('TelegramInitData: TELEGRAM_BOT_TOKEN отсутствует в .env');
            return null;
        }

        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $computedHash = bin2hex(hash_hmac('sha256', $dataCheckString, $secretKey, true));

        if (!hash_equals($computedHash, $receivedHash)) {
            return null;
        }

        return isset($parsed['user']) ? json_decode($parsed['user'], true) : null;
    }
}
