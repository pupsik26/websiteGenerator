<?php

namespace App\Http\Controllers;

use App\Services\TelegramService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramWebhookController extends Controller
{
    public function __construct(
        private readonly TelegramService $telegramService,
        private readonly UserService $userService,
    ) {}

    /**
     * Обработать webhook от Telegram.
     * Всегда отвечаем 200, иначе Telegram будет повторять доставку того же обновления.
     */
    public function handle(Request $request): JsonResponse
    {
        try {
            $message = $request->input('message', []);
            $chatId = data_get($message, 'chat.id');
            $from = data_get($message, 'from', []);
            $text = (string) data_get($message, 'text', '');

            // /start, /start <payload>, /start@BotName
            if ($chatId && ! empty($from['id']) && $this->isStartCommand($text)) {
                // Пользователь — это отправитель (from.id); в группах chat.id — это ID группы
                $this->userService->createOrUpdateFromTelegram((int) $from['id'], [
                    'first_name' => $from['first_name'] ?? null,
                    'last_name' => $from['last_name'] ?? null,
                    'username' => $from['username'] ?? null,
                ]);

                $this->telegramService->sendWelcomeMessage((int) $chatId);
            }
        } catch (Throwable $e) {
            Log::error('Telegram Webhook Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }

        return response()->json(['ok' => true]);
    }

    private function isStartCommand(string $text): bool
    {
        return preg_match('/^\/start(@\w+)?(\s|$)/u', $text) === 1;
    }
}
