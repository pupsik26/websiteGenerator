<?php

namespace App\Services;

use App\Enums\AnalyticsEventType;
use App\Enums\SiteBlock;
use App\Jobs\SendTelegramMessageJob;
use App\Models\Project;
use Illuminate\Support\Facades\Log;

readonly class LeadService
{
    public function __construct(private AnalyticsService $analytics, private TierService $tiers) {}

    /**
     * Принимает ли сайт заявки: он готов, а на видимом уровне есть форма заявки
     */
    public function isAvailable(Project $project): bool
    {
        return $project->isCompleted()
            && $this->tiers->settings($project->visibleTier())->allowsBlock(SiteBlock::LEAD);
    }

    /**
     * Отправляет заявку владельцу сайта в Telegram (задача с повторами) и пишет событие lead_received.
     * Текст заявки, имя и телефон посетителя в БД не сохраняются (только в очереди до доставки),
     * в событии нет персональных данных.
     */
    public function submit(Project $project, string $name, string $phone, ?string $message): void
    {
        $chatId = $project->user?->telegram_id;

        if ($chatId) {
            SendTelegramMessageJob::dispatch(
                (int) $chatId,
                SendTelegramMessageJob::LEAD,
                slug: $project->slug,
                lead: ['site' => $project->displayName(), 'name' => $name, 'phone' => $phone, 'message' => $message],
            );
        } else {
            Log::warning('Заявка с сайта некому доставить: у владельца нет Telegram ID', ['project_id' => $project->id]);
        }

        $this->analytics->record(AnalyticsEventType::LEAD_RECEIVED, null, $project, ['tier' => $project->visibleTier()->value]);
    }
}
