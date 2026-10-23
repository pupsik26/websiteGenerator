<?php

namespace App\Services;

use App\DTO\DesignPreset;
use App\DTO\ProjectData;
use App\Enums\AnalyticsEventType;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Exceptions\PhotoProcessingException;
use App\Exceptions\TierLimitException;
use App\Jobs\GenerateSiteJob;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

readonly class ProjectService
{
    public function __construct(
        private AnalyticsService $analytics,
        private TierService $tiers,
        private PhotoService $photos,
        private DesignPresetService $designPresets,
    ) {}

    /**
     * Создает запись проекта и запускает фоновую генерацию на выбранном уровне (по умолчанию — максимальном
     * уровне пользователя). Выбрать уровень выше своего нельзя. Лимит сайтов считается по уровню пользователя.
     *
     * @param  array{master?: ?UploadedFile, works?: list<UploadedFile>}  $photoFiles  Загруженные фото (платные уровни)
     *
     * @throws TierLimitException Достигнут лимит сайтов уровня или выбранный уровень недоступен
     * @throws PhotoProcessingException Фото не удалось обработать
     */
    public function createProject(ProjectData $data, User $user, array $photoFiles = [], ?SiteTier $requestedTier = null): Project
    {
        $userTier = $this->tiers->userTier($user);
        $tier = $requestedTier ?? $userTier;

        if (! $userTier->isAtLeast($tier)) {
            throw TierLimitException::tierUnavailable($tier);
        }

        $limitSettings = $this->tiers->settings($userTier);
        $settings = $this->tiers->settings($tier);
        $theme = $this->resolveTheme($data->themePreference, $settings->themes);

        $project = DB::transaction(function () use ($data, $user, $tier, $limitSettings, $settings, $theme, $photoFiles): Project {
            // Блокируем строку пользователя, чтобы два одновременных запроса не обошли лимит сайтов
            User::whereKey($user->id)->lockForUpdate()->first();

            if ($this->tiers->sitesUsed($user) >= $limitSettings->maxSites) {
                throw TierLimitException::sitesLimit($limitSettings->maxSites);
            }

            $stored = $settings->allowsPhotos()
                ? $this->photos->storeProjectPhotos($user->id, $photoFiles['master'] ?? null, array_slice($photoFiles['works'] ?? [], 0, $settings->maxWorkPhotos()))
                : null;

            return Project::create([
                'user_id' => $user->id,
                'slug' => $this->generateUniqueSlug($data->name.' '.$data->niche),
                'raw_data' => $data->toArray(),
                'theme' => $theme,
                'layout' => $this->getDefaultLayout(),
                'status' => ProjectStatus::PENDING,
                'tier' => $tier,
                'photos' => $stored,
            ]);
        });

        Log::info('Проект создан и отправлен в очередь', [
            'project_id' => $project->id,
            'slug' => $project->slug,
            'user_id' => $user->id,
            'theme' => $theme->value,
            'tier' => $tier->value,
        ]);

        $this->analytics->record(AnalyticsEventType::PROJECT_CREATED, $user, $project, ['theme' => $theme->value, 'tier' => $tier->value]);

        $this->dispatchGeneration($project);

        return $project->fresh();
    }

    /**
     * Повторная генерация сайта на его уровне по тем же данным. Считается в лимит повторов;
     * сайт с упавшей генерацией перезапускается бесплатно (готового результата у него не было).
     *
     * @throws TierLimitException
     */
    public function regenerate(Project $project): Project
    {
        $user = $project->user;

        if (! $this->tiers->userTier($user)->isAtLeast($project->tier)) {
            throw TierLimitException::subscriptionEnded();
        }

        return $this->restart($project, $project->tier);
    }

    /**
     * Улучшение: перегенерация на текущем (более высоком) уровне пользователя по тем же данным.
     * Обратная совместимость с POST /projects/{id}/upgrade: частный случай смены уровня.
     *
     * @throws TierLimitException
     */
    public function upgrade(Project $project): Project
    {
        $userTier = $this->tiers->userTier($project->user);

        if ($userTier->rank() <= $project->tier->rank()) {
            throw TierLimitException::alreadyAtTier();
        }

        return $this->changeTier($project, $userTier);
    }

    /**
     * Смена уровня сайта на любой не выше уровня пользователя (вверх или вниз): перегенерация по тем же
     * данным. Считается в лимит повторов (упавший сайт перезапускается бесплатно), обновляет projects.tier
     * и пишет событие site_upgraded (вверх) или site_downgraded (вниз).
     *
     * @throws TierLimitException
     */
    public function changeTier(Project $project, SiteTier $target): Project
    {
        if (! $this->tiers->userTier($project->user)->isAtLeast($target)) {
            throw TierLimitException::tierUnavailable($target);
        }

        if ($project->tier === $target) {
            throw TierLimitException::sameTier();
        }

        $previousTier = $project->tier;
        $project = $this->restart($project, $target);

        $this->analytics->record(
            $target->rank() > $previousTier->rank() ? AnalyticsEventType::SITE_UPGRADED : AnalyticsEventType::SITE_DOWNGRADED,
            $project->user,
            $project,
            ['from' => $previousTier->value, 'to' => $target->value],
        );

        return $project;
    }

    /**
     * Смена дизайн-пресета готового сайта без запроса к ИИ: лимит перегенераций не тратится.
     * Нужен видимый уровень с пресетами (у проекта и у владельца) и ключ из вариантов для этого сайта.
     * Вместе с пресетом меняется theme — его fallback_theme на случай окончания подписки.
     */
    public function changeDesignPreset(Project $project, string $key): Project
    {
        if (! $this->tiers->settings($project->visibleTier())->designPresets) {
            throw TierLimitException::designPresetsUnavailable();
        }

        if (! $project->isCompleted()) {
            throw TierLimitException::siteNotReady();
        }

        $preset = $this->designPresets->find($key);
        $allowed = array_map(
            fn (DesignPreset $option): string => $option->key,
            $this->designPresets->suggestionsFor($project->design_preset, $this->designPresets->nicheText(ProjectData::fromArray($project->raw_data))),
        );

        if ($preset === null || ! in_array($key, $allowed, true)) {
            throw TierLimitException::unknownDesignPreset();
        }

        $previous = $project->design_preset;

        if ($previous === $key) {
            return $project;
        }

        $project->update(['design_preset' => $preset->key, 'theme' => $preset->fallbackTheme]);

        $this->analytics->record(
            AnalyticsEventType::DESIGN_PRESET_CHANGED,
            $project->user,
            $project,
            ['from' => $previous, 'to' => $preset->key],
        );

        return $project;
    }

    /**
     * Сбросить сайт в ожидание и поставить генерацию на уровне $tier
     */
    private function restart(Project $project, SiteTier $tier): Project
    {
        $limit = $this->tiers->settings($this->tiers->userTier($project->user))->maxRegenerations;

        $project = DB::transaction(function () use ($project, $tier, $limit): Project {
            $locked = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isFinal()) {
                throw TierLimitException::generationInProgress();
            }

            $isFreeRetry = $locked->isFailed();

            if (! $isFreeRetry && $locked->regenerations_count >= $limit) {
                throw TierLimitException::regenerationsLimit($limit);
            }

            $locked->update([
                'tier' => $tier,
                'status' => ProjectStatus::PENDING,
                'generation_error' => null,
                'regenerations_count' => $locked->regenerations_count + ($isFreeRetry ? 0 : 1),
            ]);

            return $locked;
        });

        $this->dispatchGeneration($project);

        return $project;
    }

    private function dispatchGeneration(Project $project): void
    {
        // Адрес сайта фиксируем сейчас, в веб-запросе: route() берёт домен, на который пришла
        // заявка (актуальный адрес ngrok при локальной разработке). Воркер очереди читает
        // APP_URL один раз при старте и после смены адреса выдал бы старую ссылку.
        //
        // Сайты владельцев сложного уровня идут в приоритетную очередь (уровень на момент постановки)
        $queue = $this->tiers->userTier($project->user) === SiteTier::PREMIUM
            ? GenerateSiteJob::QUEUE_HIGH
            : GenerateSiteJob::QUEUE_DEFAULT;

        GenerateSiteJob::dispatch($project, route('site.show', $project->slug))->onQueue($queue);
    }

    /**
     * Тема из формы, если она доступна на уровне. «ИИ подберёт» и недоступные темы временно заменяются
     * первой темой уровня; при выборе ИИ итоговую тему запишет задача генерации.
     *
     * @param  list<string>  $allowed
     */
    private function resolveTheme(?string $preference, array $allowed): ProjectTheme
    {
        $theme = $preference && in_array($preference, $allowed, true) ? ProjectTheme::tryFrom($preference) : null;

        return $theme ?? ProjectTheme::tryFrom($allowed[0] ?? '') ?? ProjectTheme::MIDNIGHT;
    }

    /**
     * Генерирует гарантированно уникальный slug без цикла проверок в БД.
     */
    private function generateUniqueSlug(string $title): string
    {
        $baseSlug = Str::slug($title);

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
