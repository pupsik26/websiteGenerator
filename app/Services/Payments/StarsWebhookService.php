<?php

namespace App\Services\Payments;

use App\Exceptions\TelegramDeliveryException;
use App\Models\Payment;
use App\Models\User;
use App\Services\BillingService;
use App\Services\SubscriptionService;
use App\Services\TelegramService;
use App\Services\TierService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Обработка платёжных апдейтов Telegram Stars: pre_checkout_query и message.successful_payment.
 */
class StarsWebhookService
{
    public function __construct(
        private readonly TelegramService $telegram,
        private readonly BillingService $billing,
        private readonly TierService $tiers,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /**
     * Ответить на pre_checkout_query. Telegram ждёт ответ 10 секунд, поэтому только быстрые проверки в базе.
     *
     * @param  array<string, mixed>  $query
     */
    public function handlePreCheckout(array $query): void
    {
        $queryId = (string) ($query['id'] ?? '');

        if ($queryId === '') {
            return;
        }

        $error = $this->preCheckoutError($query);

        if ($error !== null) {
            Log::warning('Telegram Stars: pre_checkout_query отклонён', ['reason' => $error, 'payload' => $query['invoice_payload'] ?? null]);
        }

        try {
            $this->telegram->answerPreCheckoutQuery($queryId, $error === null, $error);
        } catch (TelegramDeliveryException $e) {
            Log::error('Telegram Stars: не удалось ответить на pre_checkout_query', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Обработать message.successful_payment: платёж записывается идемпотентно по telegram_payment_charge_id.
     *
     * @param  array<string, mixed>  $message
     */
    public function handleSuccessfulPayment(array $message): ?Payment
    {
        /** @var array<string, mixed> $payment */
        $payment = (array) ($message['successful_payment'] ?? []);
        $chargeId = (string) ($payment['telegram_payment_charge_id'] ?? '');
        $payload = StarsPaymentProvider::parsePayload((string) ($payment['invoice_payload'] ?? ''));
        $telegramId = (int) data_get($message, 'from.id', 0);

        $user = $telegramId > 0 ? User::where('telegram_id', $telegramId)->first() : null;

        if ($chargeId === '' || $payload === null || $user === null) {
            Log::error('Telegram Stars: успешный платёж не удалось сопоставить, нужна ручная проверка', [
                'charge_id' => $chargeId,
                'payload' => $payment['invoice_payload'] ?? null,
                'telegram_id' => $telegramId,
            ]);
            $this->telegram->sendAdminAlert("⚠️ Платёж Stars не сопоставлен с пользователем. charge_id: {$chargeId}");

            return null;
        }

        if ($payload['user_id'] !== $user->id) {
            Log::warning('Telegram Stars: payload выписан на другого пользователя, уровень выдан отправителю платежа', [
                'charge_id' => $chargeId,
            ]);
        }

        $isFirst = (bool) ($payment['is_first_recurring'] ?? false);
        $isRecurring = (bool) ($payment['is_recurring'] ?? false) || $isFirst;
        $isRenewal = $isRecurring && ! $isFirst;

        return $this->subscriptions->recordPayment(
            user: $user,
            tier: $payload['tier'],
            providerName: StarsPaymentProvider::NAME,
            paymentId: $chargeId,
            amount: (int) ($payment['total_amount'] ?? 0),
            currency: (string) ($payment['currency'] ?? StarsPaymentProvider::CURRENCY),
            isRecurring: $isRecurring,
            isRenewal: $isRenewal,
            periodEnd: $this->periodEnd($payment),
            raw: $payment,
        );
    }

    /**
     * Причина отказа в оплате (текст увидит пользователь) или null, если всё верно
     *
     * @param  array<string, mixed>  $query
     */
    private function preCheckoutError(array $query): ?string
    {
        $payload = StarsPaymentProvider::parsePayload((string) ($query['invoice_payload'] ?? ''));
        $user = $payload ? User::find($payload['user_id']) : null;

        if ($payload === null || $user === null || (int) data_get($query, 'from.id', 0) !== $user->telegram_id) {
            return 'Счёт недействителен. Откройте профиль в приложении и создайте новый.';
        }

        if (($query['currency'] ?? null) !== StarsPaymentProvider::CURRENCY) {
            return 'Оплата возможна только в Telegram Stars.';
        }

        $error = $this->billing->purchaseError($user, $payload['tier']);

        if ($error !== null) {
            return $error;
        }

        if ((int) ($query['total_amount'] ?? 0) !== $this->tiers->settings($payload['tier'])->price) {
            return 'Цена изменилась. Откройте профиль в приложении и создайте новый счёт.';
        }

        return null;
    }

    /**
     * Конец оплаченного периода: subscription_expiration_date из Telegram, а при его отсутствии 30 дней от сейчас
     *
     * @param  array<string, mixed>  $payment
     */
    private function periodEnd(array $payment): Carbon
    {
        $expiration = (int) ($payment['subscription_expiration_date'] ?? 0);

        return $expiration > 0
            ? Carbon::createFromTimestamp($expiration)
            : now()->addSeconds(StarsPaymentProvider::SUBSCRIPTION_PERIOD);
    }
}
