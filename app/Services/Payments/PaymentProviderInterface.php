<?php

namespace App\Services\Payments;

use App\Enums\SiteTier;
use App\Exceptions\TelegramDeliveryException;
use App\Models\Subscription;
use App\Models\User;

interface PaymentProviderInterface
{
    /**
     * Имя провайдера, как оно хранится в subscriptions.provider и payments.provider
     */
    public function name(): string;

    /**
     * Ссылка на оплату подписки уровня $tier за $price (в единицах валюты провайдера)
     *
     * @throws TelegramDeliveryException
     */
    public function createInvoiceLink(User $user, SiteTier $tier, int $price): string;

    /**
     * Отменить автопродление подписки у провайдера (уровень действует до конца оплаченного периода)
     *
     * @throws TelegramDeliveryException
     */
    public function cancelSubscription(Subscription $subscription): void;
}
