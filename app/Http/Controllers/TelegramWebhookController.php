<?php

namespace App\Http\Controllers;

use App\Services\TelegramService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Telegram\Bot\Api;

class TelegramWebhookController extends Controller
{
    public function __construct(
        private readonly TelegramService $telegramService,
        private readonly UserService $userService,
        private readonly Api $telegram
    ) {}

    /**
     * Обработать webhook от Telegram
     */
    public function handle(Request $request): JsonResponse
    {
        try {
            // Получаем данные обновления от Telegram
            $update = $this->telegram->getWebhookUpdate();

            // Проверяем, что это текстовое сообщение
            if ($message = $update->getMessage()) {
                $chatId = $message->getChat()->getId();
                $text = $message->getText();
                $from = $message->getFrom();

                // Если пользователь написал /start
                if ($text === '/start') {
                    // Логируем для отладки
                    \Log::info('Получен /start от пользователя', [
                        'chat_id' => $chatId,
                        'username' => $from->getUsername(),
                    ]);

                    // Сохраняем или обновляем пользователя через сервис
                    $user = $this->userService->createOrUpdateFromTelegram(
                        $chatId,
                        [
                            'first_name' => $from->getFirstName(),
                            'last_name' => $from->getLastName(),
                            'username' => $from->getUsername(),
                        ]
                    );

                    // Отправляем приветствие
                    $this->telegramService->sendWelcomeMessage($chatId);
                }
            }

            return response()->json(['ok' => true]);
        } catch (\Throwable $e) {
            // Логируем ВСЕ ошибки
            \Log::error('Ошибка в Telegram webhook', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json(['error' => 'Internal server error'], 500);
        }
    }
}
