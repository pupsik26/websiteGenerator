<?php

namespace App\Services\Payments;

use App\Enums\SiteTier;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TelegramService;

/**
 * Оплата подписки Telegram Stars (валюта XTR, период 30 дней).
 */
class StarsPaymentProvider implements PaymentProviderInterface
{
    public const string NAME = Subscription::PROVIDER_STARS;

    public const string CURRENCY = 'XTR';

    /** Единственный период подписки, который принимает Telegram (30 дней в секундах) */
    public const int SUBSCRIPTION_PERIOD = 2592000;

    public function __construct(private readonly TelegramService $telegram) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function createInvoiceLink(User $user, SiteTier $tier, int $price): string
    {
        return $this->telegram->createInvoiceLink([
            'title' => mb_substr("Подписка «{$tier->label()}»", 0, 32),
            'description' => "Уровень сайтов «{$tier->label()}» на 30 дней с автопродлением. Отменить можно в настройках подписок Telegram.",
            'payload' => self::payload($user, $tier),
            'provider_token' => '',
            'currency' => self::CURRENCY,
            'prices' => [['label' => "Подписка «{$tier->label()}»", 'amount' => $price]],
            'subscription_period' => self::SUBSCRIPTION_PERIOD,
        ]);
    }

    public function cancelSubscription(Subscription $subscription): void
    {
        $this->telegram->cancelStarSubscription(
            (int) $subscription->user->telegram_id,
            (string) $subscription->provider_subscription_id,
        );
    }

    /**
     * Payload счёта (до 128 байт): пользователь и уровень
     */
    public static function payload(User $user, SiteTier $tier): string
    {
        return "sub:{$user->id}:{$tier->value}";
    }

    /**
     * Разбор payload: ID пользователя и уровень, либо null, если формат неверный
     *
     * @return array{user_id: int, tier: SiteTier}|null
     */
    public static function parsePayload(string $payload): ?array
    {
        if (preg_match('/^sub:(\d+):([a-z]+)$/D', $payload, $matches) !== 1) {
            return null;
        }

        $tier = SiteTier::tryFrom($matches[2]);

        return $tier ? ['user_id' => (int) $matches[1], 'tier' => $tier] : null;
    }
}
