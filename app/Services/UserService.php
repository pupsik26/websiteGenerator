<?php

namespace App\Services;

use App\Models\User;

class UserService
{
    /**
     * Создать или обновить пользователя из Telegram
     */
    public function createOrUpdateFromTelegram(int $telegramId, array $userData): User
    {
        return User::updateOrCreate(
            ['telegram_id' => $telegramId],
            [
                'name' => trim(($userData['first_name'] ?? '') . ' ' . ($userData['last_name'] ?? '')),
                'username' => $userData['username'] ?? null,
                'first_name' => $userData['first_name'] ?? null,
                'email' => null, // Email пока не обязателен
                'password' => null, // Пароль не нужен для Telegram-авторизации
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
