<?php

namespace App\Services;

use Telegram\Bot\Api;

class TelegramService
{
    protected Api $telegram;

    public function __construct()
    {
        $this->telegram = new Api(config('telegram.bot_token'));
    }

    public function sendWelcomeMessage(int $chatId): void
    {
        $keyboard = [
            'inline_keyboard' => [
                [
                    [
                        'text' => '🚀 Создать сайт',
                        'web_app' => [
                            'url' => config('app.url') . '/app'
                        ]
                    ]
                ]
            ]
        ];

        $this->telegram->sendMessage([
            'chat_id' => $chatId,
            'text' => "Привет! 👋\n\nЯ помогу тебе создать красивый сайт-визитку и цифровую визитку за 2 минуты.\n\nНажми кнопку ниже, чтобы начать!",
            'reply_markup' => json_encode($keyboard),
        ]);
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
