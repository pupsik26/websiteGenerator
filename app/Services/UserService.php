<?php

namespace App\Services;

use App\Models\User;

class UserService
{
    /**
     * Создать или обновить пользователя из данных Telegram
     */
    public function createOrUpdateFromTelegram(int $telegramId, array $userData): User
    {
        $firstName = trim((string) ($userData['first_name'] ?? '')) ?: 'Пользователь';
        $lastName = trim((string) ($userData['last_name'] ?? ''));
        $username = $userData['username'] ?? null;

        $fullName = trim($firstName.' '.$lastName);

        return User::updateOrCreate(
            ['telegram_id' => $telegramId],
            [
                'name' => $fullName,
                'first_name' => $firstName,
                'last_name' => $lastName ?: null,
                'username' => $username,
            ]
        );
    }

    /**
     * Получить пользователя по Telegram ID
     */
    public function findByTelegramId(int $telegramId): ?User
    {
        return User::where('telegram_id', $telegramId)->first();
    }
}
