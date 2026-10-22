<?php

namespace App\Services;

use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\User;

class SubscriptionService
{
    /**
     * Выдать уровень вручную (provider = manual). Повторная выдача на тот же уровень продлевает
     * подписку: от конца текущего периода, если он ещё идёт, иначе от сегодня. Истёкшая подписка возвращается.
     */
    public function grantManually(User $user, SiteTier $tier, int $days): Subscription
    {
        $subscription = Subscription::firstOrNew([
            'user_id' => $user->id,
            'tier' => $tier,
            'provider' => Subscription::PROVIDER_MANUAL,
        ]);

        $start = $subscription->exists && $subscription->current_period_end->isFuture()
            ? $subscription->current_period_end
            : now();

        $subscription->fill([
            'status' => SubscriptionStatus::ACTIVE,
            'current_period_end' => $start->copy()->addDays($days),
            'canceled_at' => null,
        ])->save();

        return $subscription;
    }
}
