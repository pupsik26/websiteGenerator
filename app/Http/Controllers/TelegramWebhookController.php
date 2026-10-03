<?php

namespace App\Http\Controllers;

use App\Services\TelegramService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __construct(
        private readonly TelegramService $telegramService,
        private readonly UserService $userService,
    ) {}

    /**
     * Обработать webhook от Telegram
     */
    public function handle(Request $request): JsonResponse
    {
        try {
            $payload = $request->all();

            $chatId = data_get($payload, 'message.chat.id');
            $text = data_get($payload, 'message.text');
            $from = data_get($payload, 'message.from', []);

            if ($chatId && $text === '/start') {
                $this->userService->createOrUpdateFromTelegram(
                    (int) $chatId,
                    [
                        'first_name' => data_get($from, 'first_name', 'Пользователь'),
                        'last_name' => data_get($from, 'last_name'),
                        'username' => data_get($from, 'username'),
                    ]
                );

                $this->telegramService->sendWelcomeMessage((int) $chatId);
            }

            return response()->json(['ok' => true]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Telegram Webhook Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json(['ok' => true]);
        }
    }
}
