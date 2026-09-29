<?php

namespace App\Services;

use App\DTO\ProjectData;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProjectService
{
    public function __construct(
        private readonly AiService $aiService,
    ) {}

    /**
     * @throws \Throwable
     */
    public function createProject(ProjectData $data, User $user): Project
    {
        $project = Project::create([
            'user_id' => $user->id,
            'slug' => $this->generateUniqueSlug($data->nameNiche),
            'raw_data' => $data->toArray(),
            'theme' => ProjectTheme::MIDNIGHT,
            'layout' => $this->getDefaultLayout(),
            'status' => ProjectStatus::PENDING,
            'is_premium' => false,
        ]);

        Log::info('Проект создан', [
            'project_id' => $project->id,
            'slug' => $project->slug,
            'user_id' => $user->id,
        ]);

        // Генерируем контент через ИИ
        // TODO: На Этапе 7 заменим на GenerateSiteJob::dispatch($project)
        $this->generateContent($project, $data);

        return $project->fresh();
    }

    public function generateContent(Project $project, ProjectData $data): void
    {
        $project->update(['status' => ProjectStatus::GENERATING]);

        try {
            $aiContent = $this->aiService->generateLandingContent($data);

            $theme = $this->resolveTheme($aiContent['theme_hint'] ?? null);

            $project->update([
                'ai_content' => $aiContent,
                'theme' => $theme,
                'status' => ProjectStatus::COMPLETED,
                'generation_error' => null,
            ]);

            Log::info('Контент сгенерирован', [
                'project_id' => $project->id,
                'theme' => $theme->value,
            ]);
        } catch (\Throwable $e) {
            $project->update([
                'status' => ProjectStatus::FAILED,
                'generation_error' => $e->getMessage(),
            ]);

            Log::error('Ошибка генерации контента', [
                'project_id' => $project->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Преобразовать строку темы в Enum
     */
    private function resolveTheme(?string $themeHint): ProjectTheme
    {
        if ($themeHint === null) {
            return ProjectTheme::MIDNIGHT;
        }

        // Пытаемся найти Enum по значению
        foreach (ProjectTheme::cases() as $theme) {
            if ($theme->value === $themeHint) {
                return $theme;
            }
        }

        return ProjectTheme::MIDNIGHT;
    }

    private function generateUniqueSlug(string $nameNiche): string
    {
        $baseSlug = Str::slug($nameNiche);

        do {
            $slug = $baseSlug . '-' . Str::random(5);
        } while (Project::where('slug', $slug)->exists());

        return $slug;
    }

    private function getDefaultLayout(): array
    {
        $layouts = [
            ['hero-a', 'services', 'about', 'contacts'],
            ['hero-b', 'services', 'about', 'contacts'],
            ['hero-c', 'about', 'services', 'contacts'],
        ];

        return $layouts[array_rand($layouts)];
    }
}
