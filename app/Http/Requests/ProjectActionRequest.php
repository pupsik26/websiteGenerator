<?php

namespace App\Http\Requests;

use App\Http\Middleware\ValidateTelegramInitData;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Действия над проектом из профиля (повтор, улучшение): только для владельца.
 */
class ProjectActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Project $project */
        $project = $this->route('project');
        $telegramId = (int) ($this->attributes->get(ValidateTelegramInitData::ATTRIBUTE)['id'] ?? 0);

        return $telegramId > 0 && $project->user->telegram_id === $telegramId;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Чужой проект выглядит как несуществующий, чтобы по ответу нельзя было перебирать ID
     */
    protected function failedAuthorization(): never
    {
        throw new NotFoundHttpException;
    }
}
