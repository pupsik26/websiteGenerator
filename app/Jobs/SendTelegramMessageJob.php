<?php

namespace App\Jobs;

use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Доставка важного уведомления в Telegram с повторами.
 * Если api.telegram.org временно недоступен, сообщение не теряется,
 * а отправляется повторно в течение ~10 минут.
 */
class SendTelegramMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const string SITE_READY = 'site_ready';

    public const string GENERATION_FAILED = 'generation_failed';

    public const string PAYMENT_SUCCEEDED = 'payment_succeeded';

    public const string SUBSCRIPTION_EXPIRED = 'subscription_expired';

    public const string LEAD = 'lead';

    public int $tries = 5;

    public int $timeout = 30;

    /** Паузы между попытками, секунды */
    public array $backoff = [30, 60, 120, 300];

    public function __construct(
        public int $chatId,
        public string $type,
        public ?string $slug = null,
        public ?string $siteUrl = null,
        public ?string $tierLabel = null,
        public ?string $until = null,
        /** @var array{site: string, name: string, phone: string, message: string|null}|null */
        public ?array $lead = null,
    ) {}

    public function handle(TelegramService $telegram): void
    {
        match ($this->type) {
            self::SITE_READY => $telegram->sendSiteReadyMessage($this->chatId, (string) $this->slug, $this->siteUrl),
            self::GENERATION_FAILED => $telegram->sendErrorMessage($this->chatId),
            self::PAYMENT_SUCCEEDED => $telegram->sendPaymentSucceededMessage($this->chatId, (string) $this->tierLabel, (string) $this->until),
            self::SUBSCRIPTION_EXPIRED => $telegram->sendSubscriptionExpiredMessage($this->chatId, (string) $this->tierLabel),
            self::LEAD => $telegram->sendLeadMessage($this->chatId, (array) $this->lead),
            default => throw new InvalidArgumentException("Неизвестный тип уведомления: {$this->type}"),
        };
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Telegram: уведомление не доставлено после всех попыток', [
            'chat_id' => $this->chatId,
            'type' => $this->type,
            'slug' => $this->slug,
            'error' => TelegramService::maskToken((string) $exception?->getMessage()),
        ]);
    }
}
