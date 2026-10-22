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
     * Ссылка на счёт в Stars. subscription_period = 2592000 (30 дней) — единственное значение, которое принимает Telegram.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws TelegramDeliveryException
     */
    public function createInvoiceLink(array $params): string
    {
        return $this->call(fn () => $this->telegram->createInvoiceLink($params));
    }

    /**
     * Ответ на pre_checkout_query: Telegram ждёт его не дольше 10 секунд.
     *
     * @throws TelegramDeliveryException
     */
    public function answerPreCheckoutQuery(string $queryId, bool $ok, ?string $errorMessage = null): void
    {
        $params = ['pre_checkout_query_id' => $queryId, 'ok' => $ok];

        if (! $ok) {
            $params['error_message'] = $errorMessage ?? 'Оплата сейчас недоступна. Попробуйте позже.';
        }

        $this->call(fn () => $this->telegram->answerPreCheckoutQuery($params));
    }

    /**
     * Отменить автопродление подписки на Stars (подписка действует до конца оплаченного периода).
     *
     * @throws TelegramDeliveryException
     */
    public function cancelStarSubscription(int $telegramUserId, string $chargeId): void
    {
        $this->call(fn () => $this->telegram->post('editUserStarSubscription', [
            'user_id' => $telegramUserId,
            'telegram_payment_charge_id' => $chargeId,
            'is_canceled' => true,
        ]));
    }

    /**
     * @throws TelegramDeliveryException — повторы делает SendTelegramMessageJob
     */
    public function sendPaymentSucceededMessage(int $chatId, string $tierLabel, string $until): void
    {
        $this->send([
            'chat_id' => $chatId,
            'text' => "✅ Оплата прошла!\n\nТариф «{$tierLabel}» активен до {$until}. Новые возможности уже доступны в профиле.",
        ]);
    }

    /**
     * @throws TelegramDeliveryException — повторы делает SendTelegramMessageJob
     */
    public function sendSubscriptionExpiredMessage(int $chatId, string $tierLabel): void
    {
        $this->send([
            'chat_id' => $chatId,
            'text' => "⌛ Подписка «{$tierLabel}» закончилась.\n\nВаши сайты показываются в виде тарифа «Базовый». Оформите подписку снова в профиле, и сайты сразу вернутся к прежнему виду.",
        ]);
    }

    /**
     * Заявка с сайта владельцу. Обычный текст без разметки: данные посетителя не должны ломать сообщение.
     *
     * @param  array{site?: string, name?: string, phone?: string, message?: string|null}  $lead
     *
     * @throws TelegramDeliveryException — повторы делает SendTelegramMessageJob
     */
    public function sendLeadMessage(int $chatId, array $lead): void
    {
        $text = "Новая заявка с сайта {$lead['site']}\n\nИмя: {$lead['name']}\nТелефон: {$lead['phone']}";

        if (filled($lead['message'] ?? null)) {
            $text .= "\nСообщение: {$lead['message']}";
        }

        $this->send(['chat_id' => $chatId, 'text' => mb_substr($text, 0, 4000)]);
    }

    /**
     * @param  array<string, mixed>  $params
     *
     * @throws TelegramDeliveryException
     */
    private function send(array $params): void
    {
        $this->call(fn () => $this->telegram->sendMessage($params));
    }

    /**
     * Вызов Telegram API: любая ошибка превращается в TelegramDeliveryException без токена бота.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws TelegramDeliveryException
     */
    private function call(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            throw new TelegramDeliveryException(self::maskToken($e->getMessage()), (int) $e->getCode());
        }
    }
}
