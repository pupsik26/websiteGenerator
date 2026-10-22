<?php

namespace App\Console\Commands;

use App\Enums\SiteTier;
use App\Services\SubscriptionService;
use App\Services\TierService;
use App\Services\UserService;
use Illuminate\Console\Command;

class BillingGrant extends Command
{
    protected $signature = 'billing:grant
        {telegram_id : Telegram ID пользователя}
        {tier : Уровень: standard или premium}
        {days : На сколько дней выдать}';

    protected $description = 'Выдать пользователю платный уровень без оплаты (тест, поддержка, подарок)';

    public function handle(UserService $users, SubscriptionService $subscriptions, TierService $tiers): int
    {
        $tier = SiteTier::tryFrom((string) $this->argument('tier'));

        if (! $tier || ! $tier->isPaid()) {
            $this->error('Уровень должен быть standard или premium.');

            return self::FAILURE;
        }

        $days = (string) $this->argument('days');

        if (! ctype_digit($days) || (int) $days < 1) {
            $this->error('Число дней должно быть целым и больше нуля.');

            return self::FAILURE;
        }

        $telegramId = (string) $this->argument('telegram_id');
        $user = ctype_digit($telegramId) ? $users->findByTelegramId((int) $telegramId) : null;

        if (! $user) {
            $this->error('Пользователь с таким Telegram ID не найден. Он должен хотя бы раз открыть бота.');

            return self::FAILURE;
        }

        $subscription = $subscriptions->grantManually($user, $tier, (int) $days);

        $this->info(sprintf(
            'Уровень «%s» выдан пользователю %s до %s. Текущий уровень пользователя: %s.',
            $tier->label(),
            $user->telegram_id,
            $subscription->current_period_end->format('Y-m-d H:i'),
            $tiers->userTier($user)->label(),
        ));

        return self::SUCCESS;
    }
}
