<?php

namespace App\Services;

use App\Enums\AnalyticsEventType;
use App\Models\User;

/**
 * Обратная связь от пользователей Mini App (тестовый период): сообщение уходит владельцу сервиса в Telegram,
 * а текст дополнительно пишется в событие аналитики, чтобы отзыв не потерялся при сбое доставки.
 */
readonly class FeedbackService
{
    public function __construct(
        private TelegramService $telegram,
        private AnalyticsService $analytics,
        private TierService $tiers,
    ) {}

    /**
     * @param  array{id: int, first_name?: string, last_name?: string, username?: string}  $telegramUser
     */
    public function submit(array $telegramUser, string $message): void
    {
        $user = User::where('telegram_id', (int) $telegramUser['id'])->first();
        $tier = $this->tiers->userTier($user);
        $name = trim(($telegramUser['first_name'] ?? '').' '.($telegramUser['last_name'] ?? '')) ?: 'Без имени';
        $username = isset($telegramUser['username']) ? ' @'.$telegramUser['username'] : '';
        $sites = $user ? $this->tiers->sitesUsed($user) : 0;

        $this->analytics->record(AnalyticsEventType::FEEDBACK_RECEIVED, $user, null, [
            'telegram_id' => (int) $telegramUser['id'],
            'message' => $message,
        ]);

        $this->telegram->sendAdminAlert(
            "💬 Обратная связь\n"
            ."От: {$name}{$username} (ID {$telegramUser['id']})\n"
            ."Тариф: {$tier->label()}, сайтов: {$sites}\n\n"
            .$message
        );
    }
}
