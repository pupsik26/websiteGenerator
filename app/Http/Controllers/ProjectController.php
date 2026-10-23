<?php

namespace App\Http\Controllers;

use App\DTO\ProjectData;
use App\Http\Requests\ChangeDesignPresetRequest;
use App\Http\Requests\ChangeTierRequest;
use App\Http\Requests\ProjectActionRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Models\Project;
use App\Services\ProfileService;
use App\Services\ProjectService;
use App\Services\TelegramService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectService $projectService,
        private readonly UserService $userService,
        private readonly ProfileService $profileService,
    ) {}

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $projectData = ProjectData::fromRequest($request->validated());

        // ID и имя пользователя — только из подписанного initData, не из тела запроса
        $tgUser = $request->telegramUser();
        $telegramUserId = (int) $tgUser['id'];

        $user = $this->userService->createOrUpdateFromTelegram($telegramUserId, [
            'first_name' => $tgUser['first_name'] ?? null,
            'last_name' => $tgUser['last_name'] ?? null,
            'username' => $tgUser['username'] ?? null,
        ]);

        $project = $this->projectService->createProject($projectData, $user, [
            'master' => $request->file('master_photo'),
            'works' => array_values($request->file('work_photos', [])),
        ], $request->selectedTier());

        // Запрос к Telegram API — после отправки ответа, чтобы Mini App не ждала его
        dispatch(fn () => app(TelegramService::class)->sendGeneratingMessage($telegramUserId))
            ->afterResponse();

        return response()->json([
            'success' => true,
            'project_id' => $project->id,
            'slug' => $project->slug,
        ]);
    }

    /**
     * Повтор генерации (упавшей бесплатно, готовой — в счёт лимита повторов)
     */
    public function regenerate(ProjectActionRequest $request, Project $project): JsonResponse
    {
        $project = $this->projectService->regenerate($project);

        return response()->json(['success' => true, 'project' => $this->profileService->card($project)]);
    }

    /**
     * Улучшение сайта до текущего (более высокого) уровня пользователя
     */
    public function upgrade(ProjectActionRequest $request, Project $project): JsonResponse
    {
        $project = $this->projectService->upgrade($project);

        return response()->json(['success' => true, 'project' => $this->profileService->card($project)]);
    }

    /**
     * Смена уровня сайта на любой доступный пользователю (вверх или вниз) с перегенерацией
     */
    public function changeTier(ChangeTierRequest $request, Project $project): JsonResponse
    {
        $project = $this->projectService->changeTier($project, $request->targetTier());

        return response()->json(['success' => true, 'project' => $this->profileService->card($project)]);
    }

    /**
     * Смена стиля (дизайн-пресета) готового сайта на Pro: без перегенерации и без траты лимита повторов
     */
    public function changeDesignPreset(ChangeDesignPresetRequest $request, Project $project): JsonResponse
    {
        $project = $this->projectService->changeDesignPreset($project, $request->presetKey());

        return response()->json(['success' => true, 'project' => $this->profileService->card($project)]);
    }
}
