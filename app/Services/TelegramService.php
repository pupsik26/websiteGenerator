<?php

namespace App\Services;

use Telegram\Bot\Api;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    protected Api $telegram;

    public function __construct()
    {
        $this->telegram = new Api(config('telegram.bot_token'));
    }

    public function sendWelcomeMessage(int $chatId): void
    {
        $appUrl = config('app.url');

        if (str_starts_with($appUrl, 'http://')) {
            Log::warning('APP_URL использует http://, Telegram Web App может не работать!', ['url' => $appUrl]);
        }

        $webAppUrl = $appUrl . '/app';

        $replyMarkup = [
            'inline_keyboard' => [
                [
                    [
                        'text' => '🚀 Создать сайт',
                        'web_app' => [
                            'url' => $webAppUrl
                        ]
                    ]
                ]
            ]
        ];

        Log::info('Отправка приветствия', ['chat_id' => $chatId, 'web_app_url' => $webAppUrl]);

        try {
            $this->telegram->sendMessage([
                'chat_id' => $chatId,
                'text' => "Привет! 👋\n\nЯ помогу тебе создать красивый сайт-визитку и цифровую визитку за 2 минуты.\n\nНажми кнопку ниже, чтобы начать!",
                'reply_markup' => json_encode($replyMarkup, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (\Throwable $e) {
            Log::error('Ошибка отправки сообщения Telegram', [
                'message' => $e->getMessage(),
                'reply_markup' => json_encode($replyMarkup, JSON_UNESCAPED_UNICODE)
            ]);
        }
    }

    public function sendDocument(int $chatId, string $filePath, string $caption = ''): void
    {
        $this->telegram->sendDocument([
            'chat_id' => $chatId,
            'document' => $filePath,
            'caption' => $caption,
        ]);
    }
}
