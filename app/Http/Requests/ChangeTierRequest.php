<?php

namespace App\Http\Requests;

use App\Enums\SiteTier;
use Illuminate\Validation\Rule;

/**
 * Смена уровня сайта из профиля: только для владельца. Допустимость уровня (не выше уровня
 * пользователя) проверяет ProjectService.
 */
class ChangeTierRequest extends ProjectActionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tier' => ['required', 'string', Rule::in(SiteTier::values())],
        ];
    }

    public function messages(): array
    {
        return [
            'tier.required' => 'Выберите уровень сайта',
            'tier.in' => 'Такого тарифа не существует',
        ];
    }

    public function targetTier(): SiteTier
    {
        return SiteTier::from((string) $this->validated('tier'));
    }
}
