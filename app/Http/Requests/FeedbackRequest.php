<?php

namespace App\Http\Requests;

use App\Http\Middleware\ValidateTelegramInitData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Обратная связь из Mini App: пользователь берётся только из подписанного initData.
 */
class FeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.required' => 'Напишите, что понравилось или что улучшить',
            'message.min' => 'Напишите чуть подробнее',
            'message.max' => 'Сообщение не должно превышать 2000 символов',
        ];
    }

    /**
     * Пользователь Telegram из проверенного initData (кладёт middleware ValidateTelegramInitData)
     *
     * @return array{id: int, first_name?: string, last_name?: string, username?: string}
     */
    public function telegramUser(): array
    {
        return (array) $this->attributes->get(ValidateTelegramInitData::ATTRIBUTE, []);
    }

    public function feedbackMessage(): string
    {
        return trim((string) $this->validated('message'));
    }
}
