<?php

namespace App\Http\Controllers;

use App\DTO\ProjectData;
use App\Http\Requests\StoreProjectRequest;
use App\Models\User;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;

class ProjectController extends Controller
{
    public function __construct(
        private readonly ProjectService $projectService
    ) {}

    /**
     * Создать новый проект
     */
    public function store(StoreProjectRequest $request): JsonResponse
    {
        // 1. Получаем валидированные данные и создаем DTO
        $projectData = ProjectData::fromRequest($request->validated());

        // 2. Определяем пользователя
        // Для MVP берем первого пользователя (позже будет парсинг Telegram initData)
        $user = User::first() ?? $this->createGuestUser();

        // 3. Создаем проект через сервис
        $project = $this->projectService->createProject($projectData, $user);

        // 4. Возвращаем ответ
        return response()->json([
            'success' => true,
            'project_id' => $project->id,
            'slug' => $project->slug,
            'message' => 'Проект успешно создан',
        ]);
    }

    /**
     * Создать гостевого пользователя (временное решение для MVP)
     */
    private function createGuestUser(): User
    {
        return User::create([
            'name' => 'Гость',
            'telegram_id' => 0,
            'username' => 'guest_' . now()->timestamp,
            'first_name' => 'Гость',
        ]);
    }
}
