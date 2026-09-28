<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Telegram\Bot\Api;

class TelegramWebhookController extends Controller
{
    protected Api $telegram;
    protected TelegramService $telegramService;

    public function __construct()
    {
        $this->telegram = new Api(config('telegram.bot_token'));
        $this->telegramService = app(TelegramService::class);
    }

    public function handle(Request $request)
    {
        // Получаем данные обновления от Telegram
        $update = $this->telegram->getWebhookUpdate();

        // Проверяем, что это текстовое сообщение
        if ($message = $update->getMessage()) {
            $chatId = $message->getChat()->getId();
            $text = $message->getText();
            $from = $message->getFrom();

            // Если пользователь написал /start
            if ($text === '/start') {
                // Сохраняем или обновляем пользователя в БД
                $user = User::updateOrCreate(
                    ['telegram_id' => $chatId],
                    [
                        'name' => $from->getFirstName() . ' ' . ($from->getLastName() ?? ''),
                        'username' => $from->getUsername(),
                        'first_name' => $from->getFirstName(),
                        'email' => null, // Email пока не обязателен
                        'password' => null, // Пароль не нужен для Telegram-авторизации
                    ]
                );

                // Отправляем приветствие
                $this->telegramService->sendWelcomeMessage($chatId);
            }
        }

        // Всегда возвращаем 200 OK, чтобы Telegram знал, что мы получили сообщение
        return response()->json(['ok' => true]);
    }
}
