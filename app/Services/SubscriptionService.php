<?php

namespace App\Services;

use App\Enums\AnalyticsEventType;
use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Exceptions\TelegramDeliveryException;
use App\Jobs\SendTelegramMessageJob;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\PaymentProviderInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SubscriptionService
{
    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly PaymentProviderInterface $provider,
    ) {}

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

    /**
     * Записать платёж и выдать или продлить подписку. Идемпотентно по ID платежа у провайдера:
     * повторный апдейт ничего не меняет и возвращает null.
     *
     * Первый платёж создаёт подписку, автопродление ($isRenewal) продлевает существующую.
     * При повышении уровня старые подписки на более низкий уровень отменяются у провайдера.
     *
     * @param  array<string, mixed>  $raw
     */
    public function recordPayment(
        User $user,
        SiteTier $tier,
        string $providerName,
        string $paymentId,
        int $amount,
        string $currency,
        bool $isRecurring,
        bool $isRenewal,
        Carbon $periodEnd,
        array $raw = [],
    ): ?Payment {
        try {
            $payment = DB::transaction(function () use ($user, $tier, $providerName, $paymentId, $amount, $currency, $isRecurring, $isRenewal, $periodEnd, $raw): ?Payment {
                if (Payment::where('provider', $providerName)->where('provider_payment_id', $paymentId)->exists()) {
                    return null;
                }

                $subscription = $this->grantPaid($user, $tier, $providerName, $paymentId, $isRenewal, $periodEnd);

                return Payment::create([
                    'user_id' => $user->id,
                    'subscription_id' => $subscription->id,
                    'provider' => $providerName,
                    'provider_payment_id' => $paymentId,
                    'tier' => $tier,
                    'amount' => $amount,
                    'currency' => $currency,
                    'is_recurring' => $isRecurring,
                    'paid_at' => now(),
                    'raw' => $raw ?: null,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Параллельный дубль того же апдейта успел записаться раньше
            return null;
        }

        if ($payment === null) {
            return null;
        }

        $this->analytics->record(AnalyticsEventType::PAYMENT_SUCCEEDED, $user, payload: [
            'tier' => $tier->value,
            'amount' => $amount,
            'currency' => $currency,
            'renewal' => $isRenewal,
        ]);

        if ($isRenewal) {
            $this->analytics->record(AnalyticsEventType::SUBSCRIPTION_RENEWED, $user, payload: ['tier' => $tier->value]);
        } else {
            $this->cancelLowerTiers($user, $tier);
        }

        SendTelegramMessageJob::dispatch(
            (int) $user->telegram_id,
            SendTelegramMessageJob::PAYMENT_SUCCEEDED,
            tierLabel: $tier->label(),
            until: $periodEnd->copy()->timezone((string) config('stats.timezone'))->format('d.m.Y'),
        );

        return $payment;
    }

    /**
     * Перевести в expired подписки, у которых закончился период и льготные дни, и сообщить пользователям.
     * Сайты возвращаются к простому виду сами: уровень пользователя считается по подпискам (см. TierService).
     */
    public function expireDue(): int
    {
        $due = Subscription::query()
            ->whereIn('status', [SubscriptionStatus::ACTIVE, SubscriptionStatus::CANCELED])
            ->where('current_period_end', '<', now()->subDays((int) config('billing.grace_days', 7)))
            ->with('user')
            ->get();

        foreach ($due as $subscription) {
            $subscription->update(['status' => SubscriptionStatus::EXPIRED]);

            $this->analytics->record(AnalyticsEventType::SUBSCRIPTION_EXPIRED, $subscription->user, payload: [
                'tier' => $subscription->tier->value,
                'provider' => $subscription->provider,
            ]);

            SendTelegramMessageJob::dispatch(
                (int) $subscription->user->telegram_id,
                SendTelegramMessageJob::SUBSCRIPTION_EXPIRED,
                tierLabel: $subscription->tier->label(),
            );
        }

        return $due->count();
    }

    /**
     * Подписка после оплаты: первый платёж создаёт новую, автопродление продлевает
     * последнюю подписку этого уровня у провайдера.
     */
    private function grantPaid(User $user, SiteTier $tier, string $providerName, string $paymentId, bool $isRenewal, Carbon $periodEnd): Subscription
    {
        $subscription = $isRenewal
            ? Subscription::where('user_id', $user->id)
                ->where('tier', $tier->value)
                ->where('provider', $providerName)
                ->latest('id')
                ->first()
            : null;

        if ($subscription === null) {
            // ID первого платежа нужен для отмены подписки у провайдера
            $subscription = new Subscription([
                'user_id' => $user->id,
                'tier' => $tier,
                'provider' => $providerName,
                'provider_subscription_id' => $paymentId,
                'status' => SubscriptionStatus::ACTIVE,
            ]);
        } elseif ($subscription->status === SubscriptionStatus::EXPIRED) {
            $subscription->status = SubscriptionStatus::ACTIVE;
            $subscription->canceled_at = null;
        }

        $subscription->current_period_end = $periodEnd;
        $subscription->save();

        return $subscription;
    }

    /**
     * Повышение уровня: старые действующие подписки на более низкий уровень отменяются у провайдера
     * (без автопродления, до конца оплаченного периода). Перерасчёта нет.
     */
    private function cancelLowerTiers(User $user, SiteTier $tier): void
    {
        $lower = Subscription::where('user_id', $user->id)
            ->where('provider', $this->provider->name())
            ->where('status', SubscriptionStatus::ACTIVE)
            ->where('current_period_end', '>', now())
            ->get()
            ->filter(fn (Subscription $subscription) => $subscription->tier->rank() < $tier->rank());

        foreach ($lower as $subscription) {
            try {
                $this->provider->cancelSubscription($subscription);
            } catch (TelegramDeliveryException $e) {
                Log::error('Не удалось отменить прежнюю подписку при повышении уровня', [
                    'subscription_id' => $subscription->id,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            $subscription->update(['status' => SubscriptionStatus::CANCELED, 'canceled_at' => now()]);
        }
    }
}
