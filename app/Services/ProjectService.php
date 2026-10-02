<?php

namespace App\Services;

use App\DTO\ProjectData;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Jobs\GenerateSiteJob;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

readonly class ProjectService
{

    /**
     * Создает запись проекта и запускает фоновую генерацию.
     */
    public function createProject(ProjectData $data, User $user): Project
    {
        $theme = ProjectTheme::tryFrom($data->themePreference) ?? ProjectTheme::MIDNIGHT;

        $project = Project::create([
            'user_id' => $user->id,
            'slug' => $this->generateUniqueSlug($data->nameNiche),
            'raw_data' => $data->toArray(),
            'theme' => $theme,
            'layout' => $this->getDefaultLayout(),
            'status' => ProjectStatus::PENDING,
            'is_premium' => false,
        ]);

        Log::info('Проект создан и отправлен в очередь', [
            'project_id' => $project->id,
            'slug' => $project->slug,
            'user_id' => $user->id,
            'theme' => $theme->value,
        ]);

        GenerateSiteJob::dispatch($project);

        return $project->fresh();
    }

    /**
     * Генерирует гарантированно уникальный slug без цикла проверок в БД.
     */
    private function generateUniqueSlug(string $nameNiche): string
    {
        $baseSlug = Str::slug($nameNiche);

        return $baseSlug . '-' . Str::ulid()->toBase32();
    }

    /**
     * Возвращает случайную структуру макета для разнообразия.
     */
    private function getDefaultLayout(): array
    {
        $layouts = [
            ['hero-a', 'services', 'about', 'contacts'],
            ['hero-b', 'services', 'about', 'contacts'],
            ['hero-c', 'about', 'services', 'contacts'],
        ];

        return $layouts[array_rand($layouts)];
    }

    /**
     * Получает проект по slug с кэшированием (24 часа).
     * Мы кэшируем только ID, чтобы избежать проблем сериализации моделей (__PHP_Incomplete_Class).
     */
    public function getProjectBySlug(string $slug): ?Project
    {
        $cacheKey = "project:slug:{$slug}";

        $projectId = Cache::remember($cacheKey, 86400, function () use ($slug) {
            $project = Project::where('slug', $slug)->first();
            return $project ? $project->id : null;
        });

        if (!$projectId) {
            return null;
        }

        return Project::find($projectId);
    }

    public function getUserProjects(User $user): Collection
    {
        $cacheKey = "project:user:{$user->id}";

        return Cache::remember($cacheKey, 900, function () use ($user) {
            return $user->projects()->orderBy('created_at', 'desc')->get();
        });
    }

    /**
     * Инвалидация кэша при обновлении проекта
     */
    public function invalidateProjectCache(Project $project): void
    {
//        Cache::forget("project:slug:{$project->slug}");
//        Cache::forget("project:user:{$project->user_id}");

        $slugKey = "project:slug:{$project->slug}";
        $userKey = "project:user:{$project->user_id}";

        Cache::forget($slugKey);
        Cache::forget($userKey);

        Log::info('Кэш проекта инвалидирован', [
            'project_id' => $project->id,
            'cleared_keys' => [$slugKey, $userKey],
        ]);
    }

}
