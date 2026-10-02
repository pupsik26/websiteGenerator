<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class UserService
{
    private const int CACHE_TTL = 3600;

    public function createOrUpdateFromTelegram(int $telegramId, array $userData): User
    {
        $firstName = $userData['first_name'] ?? 'Пользователь';
        $lastName = $userData['last_name'] ?? '';
        $username = $userData['username'] ?? null;

        $fullName = trim($firstName . ' ' . $lastName);

        $user = User::updateOrCreate(
            ['telegram_id' => $telegramId],
            [
                'name' => $fullName,
                'first_name' => $firstName,
                'last_name' => $lastName ?: null,
                'username' => $username,
            ]
        );

        Cache::put($this->getCacheKey($telegramId), $user, self::CACHE_TTL);

        return $user;
    }

    /**
     * Получить пользователя по Telegram ID
     */
    public function findByTelegramId(int $telegramId): ?User
    {
        $cacheKey = $this->getCacheKey($telegramId);

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($telegramId) {
            return User::where('telegram_id', $telegramId)->first();
        });
    }

    /**
     * Инвалидация кэша при удалении пользователя
     */
    public function invalidateCache(int $telegramId): void
    {
        Cache::forget($this->getCacheKey($telegramId));
    }

    private function getCacheKey(int $telegramId): string
    {
        return "user:telegram:{$telegramId}";
    }
}
