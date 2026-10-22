<?php

namespace App\Services;

use App\DTO\ProjectData;
use App\Enums\AnalyticsEventType;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Jobs\GenerateSiteJob;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

readonly class ProjectService
{
    public function __construct(private AnalyticsService $analytics) {}

    /**
     * Создает запись проекта и запускает фоновую генерацию.
     */
    public function createProject(ProjectData $data, User $user): Project
    {
        $theme = ($data->themePreference ? ProjectTheme::tryFrom($data->themePreference) : null)
            ?? ProjectTheme::MIDNIGHT;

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

        $this->analytics->record(AnalyticsEventType::PROJECT_CREATED, $user, $project, ['theme' => $theme->value]);

        // Адрес сайта фиксируем сейчас, в веб-запросе: route() берёт домен, на который пришла
        // заявка (актуальный адрес ngrok при локальной разработке). Воркер очереди читает
        // APP_URL один раз при старте и после смены адреса выдал бы старую ссылку.
        GenerateSiteJob::dispatch($project, route('site.show', $project->slug));

        return $project->fresh();
    }

    /**
     * Генерирует гарантированно уникальный slug без цикла проверок в БД.
     */
    private function generateUniqueSlug(string $nameNiche): string
    {
        $baseSlug = Str::slug($nameNiche);

        return $baseSlug.'-'.Str::ulid()->toBase32();
    }

    /**
     * Случайный порядок блоков для разнообразия (выводится в site/show.blade.php).
     */
    private function getDefaultLayout(): array
    {
        $layouts = [
            ['hero', 'services', 'about', 'contacts'],
            ['hero', 'about', 'services', 'contacts'],
        ];

        return $layouts[array_rand($layouts)];
    }
}
