<?php

namespace App\Jobs;

use App\Ai\Exceptions\AiGenerationException;
use App\DTO\ProjectData;
use App\Enums\AnalyticsEventType;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Models\Project;
use App\Services\AiService;
use App\Services\AnalyticsService;
use App\Services\DesignPresetService;
use App\Services\TierService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Генерация контента сайта.
 *
 * Тайминги согласованы:
 *   - один запрос к ИИ: до 60–90 с по уровню сайта (billing.tiers.*.ai_timeout) + до 15 с на IAM-токен;
 *   - $timeout = 120 с — с запасом на один такой запрос (ai_timeout уровня не должен превышать 100 с);
 *   - retry_after очереди (config/queue.php) = 180 с > $timeout, иначе задачу возьмёт второй воркер;
 *   - всего не больше $tries = 3 запросов к ИИ на проект.
 */
class GenerateSiteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Очередь сложного уровня: воркеры берут её раньше default (queue:work --queue=high,default) */
    public const string QUEUE_HIGH = 'high';

    public const string QUEUE_DEFAULT = 'default';

    public int $timeout = 120;

    public int $tries = 3;

    /** Паузы между попытками, секунды */
    public array $backoff = [10, 30];

    public bool $failOnTimeout = true;

    /**
     * @param  string|null  $siteUrl  Публичная ссылка на сайт, вычисленная при создании проекта.
     *                                null — построить из APP_URL.
     */
    public function __construct(
        public Project $project,
        public ?string $siteUrl = null,
    ) {}

    /**
     * Не даём двум воркерам одновременно генерировать один и тот же проект.
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping((string) $this->project->id))
                ->dontRelease()
                ->expireAfter($this->timeout + 60),
        ];
    }

    public function handle(AiService $aiService, AnalyticsService $analytics, TierService $tiers, DesignPresetService $designPresets): void
    {
        $this->project->refresh();

        // Задача могла прийти повторно, когда сайт уже готов
        if ($this->project->isCompleted()) {
            return;
        }

        $this->project->update([
            'status' => ProjectStatus::GENERATING,
            'generation_error' => null,
        ]);

        try {
            $aiContent = $aiService->generateLandingContent(
                ProjectData::fromArray($this->project->raw_data),
                $tiers->settings($this->project->tier),
            );
        } catch (AiGenerationException $e) {
            Log::warning("Job: ошибка генерации (попытка {$this->attempts()}/{$this->tries})", [
                'project_id' => $this->project->id,
                'error' => $e->getMessage(),
                'retryable' => $e->retryable,
            ]);

            if (! $e->retryable) {
                // Повторять бессмысленно (нет ключа, нет доступа) — сразу в failed()
                $this->fail($e);

                return;
            }

            throw $e;
        }

        // Оформление, выбранное ИИ, живёт в колонках проекта, а не в ai_content
        $layout = $aiContent['layout'] ?? null;
        $theme = isset($aiContent['theme']) ? ProjectTheme::tryFrom($aiContent['theme']) : null;
        // Пресет есть только на уровне с design_presets и выбором «ИИ подберёт»; тема тогда — его fallback_theme,
        // её покажем, если видимый уровень опустится ниже Pro. В остальных случаях старый пресет сбрасывается.
        $designPreset = $designPresets->find($aiContent['design_preset'] ?? null);
        unset($aiContent['layout'], $aiContent['theme'], $aiContent['design_preset']);

        $this->project->update(array_filter([
            'ai_content' => $aiContent,
            'status' => ProjectStatus::COMPLETED,
            'layout' => $layout,
            'theme' => $designPreset ? $designPreset->fallbackTheme : $theme,
        ], fn ($value) => $value !== null) + ['design_preset' => $designPreset?->key]);

        $analytics->record(AnalyticsEventType::SITE_GENERATED, $this->project->user, $this->project);

        Log::info('Job: сайт успешно сгенерирован', [
            'project_id' => $this->project->id,
            'slug' => $this->project->slug,
            'theme' => $this->project->theme->value,
            'design_preset' => $this->project->design_preset,
        ]);

        // Отдельная задача с повторами: сбой связи с Telegram не должен терять ссылку на сайт
        if ($chatId = $this->project->user?->telegram_id) {
            SendTelegramMessageJob::dispatch(
                $chatId,
                SendTelegramMessageJob::SITE_READY,
                $this->project->slug,
                $this->siteUrl,
            );
        }
    }

    /**
     * Вызывается один раз, когда попытки исчерпаны или задача провалена через fail().
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('Job: генерация провалена окончательно', [
            'project_id' => $this->project->id,
            'error' => $exception?->getMessage(),
        ]);

        $this->project->update([
            'status' => ProjectStatus::FAILED,
            'generation_error' => mb_substr((string) $exception?->getMessage(), 0, 1000),
        ]);

        app(AnalyticsService::class)->record(AnalyticsEventType::GENERATION_FAILED, $this->project->user, $this->project, [
            'error' => mb_substr((string) $exception?->getMessage(), 0, 200),
        ]);

        if ($chatId = $this->project->user?->telegram_id) {
            SendTelegramMessageJob::dispatch($chatId, SendTelegramMessageJob::GENERATION_FAILED);
        }
    }
}
