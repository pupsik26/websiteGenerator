<?php

namespace App\Http\Requests;

/**
 * Смена стиля сайта из профиля: только для владельца. Доступность пресета (уровень Pro, готовый сайт,
 * ключ из вариантов для этого сайта) проверяет ProjectService.
 */
class ChangeDesignPresetRequest extends ProjectActionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preset' => ['required', 'string', 'max:40'],
        ];
    }

    public function messages(): array
    {
        return [
            'preset.required' => 'Выберите стиль сайта',
            'preset.max' => 'Такого стиля не существует',
        ];
    }

    public function presetKey(): string
    {
        return (string) $this->validated('preset');
    }
}
