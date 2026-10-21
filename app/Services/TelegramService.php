<?php

namespace App\Services;

use App\Exceptions\TelegramDeliveryException;
use Illuminate\Support\Facades\Log;
use Telegram\Bot\Api;
use Telegram\Bot\Keyboard\Keyboard;
use Throwable;

class TelegramService
{
    public function __construct(
        protected Api $telegram
    ) {}

    /**
     * Убирает токен бота из текста ошибки: SDK кладёт в исключение URL вида
     * https://api.telegram.org/bot<TOKEN>/sendMessage
     */
    public static function maskToken(string $text): string
    {
        return preg_replace('~bot\d+:[A-Za-z0-9_-]+~', 'bot***', $text) ?? $text;
    }

    /**
     * Приветствие на /start. Ошибки не пробрасываются: вебхук всегда должен ответить 200.
     */
    public function sendWelcomeMessage(int $chatId): void
    {
        $keyboard = Keyboard::make()
            ->inline()
            ->row([
                Keyboard::button([
                    'text' => '🚀 Создать сайт',
                    'web_app' => ['url' => route('miniapp.index')],
                ]),
            ]);

        try {
            $this->send([
                'chat_id' => $chatId,
                'text' => "Привет! 👋\n\nЯ помогу тебе создать красивый сайт-визитку и цифровую визитку за 2 минуты.\n\nНажми кнопку ниже, чтобы начать!",
                'reply_markup' => $keyboard,
            ]);
        } catch (TelegramDeliveryException $e) {
            Log::error('Ошибка отправки приветствия', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Уведомление о начале генерации. Не критично — ошибки только логируются.
     */
    public function sendGeneratingMessage(int $chatId): void
    {
        try {
            $this->send([
                'chat_id' => $chatId,
                'text' => "⏳ Отлично! Нейросеть уже создает ваш уникальный сайт.\n\nЭто займет около минуты. Мы пришлем готовую ссылку, как только всё будет готово!",
            ]);
        } catch (TelegramDeliveryException $e) {
            Log::warning('Не удалось отправить сообщение о начале генерации', ['chat_id' => $chatId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @throws TelegramDeliveryException — повторы делает SendTelegramMessageJob
     */
    public function sendSiteReadyMessage(int $chatId, string $slug, ?string $siteUrl = null): void
    {
        $siteUrl ??= route('site.show', $slug);

        $this->send([
            'chat_id' => $chatId,
            'text' => "🎉 Ваш сайт готов!\n\nНейросеть создала уникальный дизайн и продающие тексты.\n\n🔗 Откройте ваш сайт: {$siteUrl}",
        ]);
    }

    /**
     * @throws TelegramDeliveryException — повторы делает SendTelegramMessageJob
     */
    public function sendErrorMessage(int $chatId): void
    {
        $this->send([
            'chat_id' => $chatId,
            'text' => '⚠️ К сожалению, при создании сайта произошла ошибка. Попробуйте запустить генерацию еще раз командой /start.',
        ]);
    }

    /**
     * Алерт владельцу в личный чат (TELEGRAM_ADMIN_CHAT_ID). Без заданного чата ничего не делает.
     * Ошибки только логируются: алерт не должен ронять обработчик упавшей задачи.
     */
    public function sendAdminAlert(string $text): void
    {
        $chatId = (string) config('services.telegram.admin_chat_id');

        if ($chatId === '') {
            return;
        }

        try {
            $this->send([
                'chat_id' => $chatId,
                'text' => mb_substr($text, 0, 4000),
            ]);
        } catch (TelegramDeliveryException $e) {
            Log::warning('Не удалось отправить алерт владельцу', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @throws TelegramDeliveryException
     */
    private function send(array $params): void
    {
        try {
            $this->telegram->sendMessage($params);
        } catch (Throwable $e) {
            throw new TelegramDeliveryException(self::maskToken($e->getMessage()), (int) $e->getCode());
        }
    }
}
