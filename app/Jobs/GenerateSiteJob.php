<?php

namespace App\Jobs;

use App\DTO\ProjectData;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Services\AiService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateSiteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 120;
    public $tries = 3;

    public function __construct(
        public Project $project
    ) {}

    public function handle(AiService $aiService, TelegramService $telegramService): void
    {
        $this->project->update([
            'status' => ProjectStatus::GENERATING,
            'generation_error' => null,
        ]);

        try {
            $data = ProjectData::fromArray($this->project->raw_data);
            $aiContent = $aiService->generateLandingContent($data);

            $this->project->update([
                'ai_content' => $aiContent,
                'theme' => $this->resolveTheme($aiContent['theme_hint'] ?? null),
                'status' => ProjectStatus::COMPLETED,
            ]);

            Log::info('Job: Сайт успешно сгенерирован', [
                'project_id' => $this->project->id,
                'slug' => $this->project->slug,
            ]);

            if ($this->project->user->telegram_id > 100000) {
                try {
                    $telegramService->sendSiteReadyMessage(
                        (int) $this->project->user->telegram_id,
                        $this->project->slug
                    );
                } catch (\Throwable $e) {
                    Log::warning('Не удалось уведомить пользователя (возможно, заблокировал бота)', [
                        'project_id' => $this->project->id,
                        'telegram_id' => $this->project->user->telegram_id,
                        'error' => $e->getMessage()
                    ]);
                }
            }

        } catch (\Throwable $e) {
            $this->project->update([
                'status' => ProjectStatus::FAILED,
                'generation_error' => $e->getMessage(),
            ]);

            Log::error('Job: Ошибка генерации сайта', [
                'project_id' => $this->project->id,
                'error' => $e->getMessage(),
            ]);

            if ($this->project->user->telegram_id > 100000) {
                try {
                    $telegramService->sendErrorMessage((int) $this->project->user->telegram_id);
                } catch (\Throwable $notifyError) {
                    Log::warning('Не удалось отправить уведомление об ошибке', [
                        'error' => $notifyError->getMessage()
                    ]);
                }
            }

            throw $e;
        }
    }

    private function resolveTheme(?string $themeHint): \App\Enums\ProjectTheme
    {
        if ($themeHint === null) {
            return \App\Enums\ProjectTheme::MIDNIGHT;
        }

        foreach (\App\Enums\ProjectTheme::cases() as $theme) {
            if ($theme->value === $themeHint) {
                return $theme;
            }
        }

        return \App\Enums\ProjectTheme::MIDNIGHT;
    }
}
