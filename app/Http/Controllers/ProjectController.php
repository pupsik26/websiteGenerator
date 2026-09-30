<?php

namespace App\Http\Controllers;

use App\DTO\ProjectData;
use App\Http\Requests\StoreProjectRequest;
use App\Services\ProjectService;
use App\Services\TelegramService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectService $projectService,
        private readonly UserService $userService,
        private readonly TelegramService $telegramService,
    ) {}

    public function store(StoreProjectRequest $request): JsonResponse
    {
        $projectData = ProjectData::fromRequest($request->validated());

        $telegramUserId = (int) $request->input('telegram_user_id');
        $tgUserData = $request->input('tg_user_data', []);

        $user = $this->userService->createOrUpdateFromTelegram(
            $telegramUserId,
            [
                'first_name' => $tgUserData['first_name'] ?? 'Пользователь',
                'last_name' => $tgUserData['last_name'] ?? null,
                'username' => $tgUserData['username'] ?? null,
            ]
        );

        $project = $this->projectService->createProject($projectData, $user);

        if ($telegramUserId > 100000) {
            $this->telegramService->sendGeneratingMessage($telegramUserId);
        }

        return response()->json([
            'success' => true,
            'project_id' => $project->id,
            'slug' => $project->slug,
        ]);
    }
}
