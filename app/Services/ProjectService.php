<?php

namespace App\Services;

use App\DTO\ProjectData;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Str;

class ProjectService
{
    /**
     * Создать новый проект
     */
    public function createProject(ProjectData $data, User $user): Project
    {
        // Генерируем уникальный slug
        $slug = $this->generateUniqueSlug($data->nameNiche);

        // Создаем проект
        $project = Project::create([
            'user_id' => $user->id,
            'slug' => $slug,
            'raw_data' => $data->toArray(),
            'theme' => 'midnight', // Временно, позже выберет ИИ
            'layout' => $this->getDefaultLayout(),
            'is_premium' => false,
        ]);

        // Логируем для отладки
        \Log::info('Проект создан', [
            'project_id' => $project->id,
            'slug' => $project->slug,
            'user_id' => $user->id,
        ]);

        return $project;
    }

    /**
     * Генерация уникального slug
     */
    private function generateUniqueSlug(string $nameNiche): string
    {
        $baseSlug = Str::slug($nameNiche);

        do {
            $slug = $baseSlug . '-' . Str::random(5);
        } while (Project::where('slug', $slug)->exists());

        return $slug;
    }

    /**
     * Получить layout по умолчанию
     */
    private function getDefaultLayout(): array
    {
        // В будущем можно рандомизировать или выбирать на основе ниши
        $layouts = [
            ['hero-a', 'services', 'about', 'contacts'],
            ['hero-b', 'services', 'about', 'contacts'],
            ['hero-c', 'about', 'services', 'contacts'],
        ];

        return $layouts[array_rand($layouts)];
    }
}
