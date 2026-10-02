<?php

namespace App\Jobs;

use App\DTO\ProjectData;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Services\AiService;
use App\Services\ProjectService;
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

    public int $timeout = 120;
    public int $tries = 3;

    public function __construct(
        public Project $project
    ) {}

    /**
     * ✅ ВАЖНО: ProjectService внедряется СЮДА, а не в конструктор.
     * Laravel сам подставит его при выполнении Job'а.
     */
    public function handle(
        AiService $aiService,
        TelegramService $telegramService,
        ProjectService $projectService
    ): void {
        $this->project->update([
            'status' => ProjectStatus::GENERATING,
            'generation_error' => null,
        ]);

        try {
            $data = ProjectData::fromArray($this->project->raw_data);
            $aiContent = $aiService->generateLandingContent($data);

            $this->project->update([
                'ai_content' => $aiContent,
                'status' => ProjectStatus::COMPLETED,
            ]);

            $projectService->invalidateProjectCache($this->project);

            Log::info('Job: Сайт успешно сгенерирован', [
                'project_id' => $this->project->id,
                'slug' => $this->project->slug,
                'theme' => $this->project->theme->value,
            ]);

            if ($this->project->user->telegram_id > 100000) {
                try {
                    $telegramService->sendSiteReadyMessage(
                        (int) $this->project->user->telegram_id,
                        $this->project->slug
                    );
                } catch (\Throwable $e) {
                    Log::warning('Не удалось отправить сообщение о готовности', [
                        'project_id' => $this->project->id,
                        'error' => $e->getMessage()
                    ]);
                }
            }

        } catch (\Throwable $e) {
            Log::warning("Job: Ошибка генерации (попытка {$this->attempts()}/{$this->tries})", [
                'project_id' => $this->project->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Вызывается ТОЛЬКО ОДИН РАЗ, когда все попытки исчерпаны.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Job: Все попытки генерации исчерпаны. Задача провалена.', [
            'project_id' => $this->project->id,
            'error' => $exception->getMessage(),
        ]);

        $this->project->update([
            'status' => ProjectStatus::FAILED,
            'generation_error' => $exception->getMessage(),
        ]);

        app(ProjectService::class)->invalidateProjectCache($this->project);

        if ($this->project->user->telegram_id > 100000) {
            try {
                app(TelegramService::class)->sendErrorMessage((int) $this->project->user->telegram_id);
            } catch (\Throwable $notifyError) {
                Log::warning('Не удалось отправить финальное уведомление об ошибке', [
                    'error' => $notifyError->getMessage()
                ]);
            }
        }
    }
}
