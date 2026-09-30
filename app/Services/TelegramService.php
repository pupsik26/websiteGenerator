<?php

namespace App\Services;

use Telegram\Bot\Api;
use Telegram\Bot\Keyboard\Keyboard;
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
        $keyboard = Keyboard::make()
            ->inline()
            ->row([
                Keyboard::button([
                    'text' => '🚀 Создать сайт',
                    'web_app' => [
                        'url' => config('app.url') . '/app'
                    ]
                ])
            ]);

        try {
            $this->telegram->sendMessage([
                'chat_id' => $chatId,
                'text' => "Привет! 👋\n\nЯ помогу тебе создать красивый сайт-визитку и цифровую визитку за 2 минуты.\n\nНажми кнопку ниже, чтобы начать!",
                'reply_markup' => $keyboard,
            ]);
            Log::info('Приветствие успешно отправлено', ['chat_id' => $chatId]);
        } catch (\Throwable $e) {
            Log::error('Ошибка отправки приветствия', ['error' => $e->getMessage()]);
        }
    }

    public function sendSiteReadyMessage(int $chatId, string $slug): void
    {
        $siteUrl = config('app.url') . '/site/' . $slug;

        try {
            $this->telegram->sendMessage([
                'chat_id' => $chatId,
                'text' => "🎉 Ваш сайт готов!\n\nНейросеть создала уникальный дизайн и продающие тексты.\n\n🔗 Откройте ваш сайт: {$siteUrl}",
            ]);
        } catch (\Throwable $e) {
            Log::warning('Не удалось отправить сообщение о готовности', ['error' => $e->getMessage()]);
        }
    }

    public function sendErrorMessage(int $chatId): void
    {
        try {
            $this->telegram->sendMessage([
                'chat_id' => $chatId,
                'text' => "⚠️ К сожалению, при создании сайта произошла ошибка. Попробуйте запустить генерацию еще раз командой /start.",
            ]);
        } catch (\Throwable $e) {
            Log::warning('Не удалось отправить сообщение об ошибке', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Уведомление о начале генерации
     */
    public function sendGeneratingMessage(int $chatId): void
    {
        try {
            $this->telegram->sendMessage([
                'chat_id' => $chatId,
                'text' => "⏳ Отлично! Нейросеть уже создает ваш уникальный сайт.\n\nЭто займет около минуты. Мы пришлем готовую ссылку, как только всё будет готово!",
            ]);
        } catch (\Throwable $e) {
            Log::warning('Не удалось отправить сообщение о начале генерации', ['error' => $e->getMessage()]);
        }
    }
}
