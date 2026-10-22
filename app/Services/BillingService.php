<?php

namespace App\Services;

use App\Enums\SiteTier;
use App\Exceptions\TelegramDeliveryException;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\PaymentProviderInterface;
use Illuminate\Validation\ValidationException;

/**
 * Покупка уровня: проверка условий и создание счёта через провайдера оплаты.
 */
class BillingService
{
    public function __construct(
        private readonly TierService $tiers,
        private readonly PaymentProviderInterface $provider,
    ) {}

    public function paymentsEnabled(): bool
    {
        return (bool) config('billing.payments_enabled', false);
    }

    /**
     * Платный уровень, который действует прямо сейчас (льготные дни и test_tier не считаются):
     * пока подписка в льготном периоде, её можно оплатить заново.
     */
    public function paidTier(?User $user): SiteTier
    {
        $tier = SiteTier::BASIC;

        if ($user === null || ! $user->exists) {
            return $tier;
        }

        foreach (Subscription::where('user_id', $user->id)->entitling(0)->get() as $subscription) {
            $tier = SiteTier::max($tier, $subscription->tier);
        }

        return $tier;
    }

    /**
     * Уровни, которые пользователь может купить сейчас: выше текущего платного, с ценой больше нуля.
     * При выключенной оплате список пуст.
     *
     * @return list<SiteTier>
     */
    public function purchasableTiers(?User $user): array
    {
        if (! $this->paymentsEnabled()) {
            return [];
        }

        $current = $this->paidTier($user);

        return array_values(array_filter(
            SiteTier::cases(),
            fn (SiteTier $tier) => $this->canPurchase($tier, $current),
        ));
    }

    /**
     * Условия покупки без учёта выключателя оплаты
     */
    public function canPurchase(SiteTier $tier, SiteTier $current): bool
    {
        return $tier->isPaid()
            && $tier->rank() > $current->rank()
            && $this->tiers->settings($tier)->price > 0;
    }

    /**
     * Причина, по которой уровень купить нельзя, либо null, если можно
     */
    public function purchaseError(?User $user, SiteTier $tier): ?string
    {
        if (! $this->paymentsEnabled()) {
            return 'Оплата пока недоступна.';
        }

        if (! $tier->isPaid() || $this->tiers->settings($tier)->price <= 0) {
            return 'Этот уровень нельзя купить.';
        }

        if ($tier->rank() <= $this->paidTier($user)->rank()) {
            return 'У вас уже есть этот уровень или выше.';
        }

        return null;
    }

    /**
     * Ссылка на счёт для Telegram.WebApp.openInvoice
     *
     * @throws ValidationException — покупка недоступна
     * @throws TelegramDeliveryException — Telegram не создал счёт
     */
    public function createInvoiceLink(User $user, SiteTier $tier): string
    {
        $error = $this->purchaseError($user, $tier);

        if ($error !== null) {
            throw ValidationException::withMessages(['tier' => $error]);
        }

        return $this->provider->createInvoiceLink($user, $tier, $this->tiers->settings($tier)->price);
    }
}
