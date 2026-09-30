<?php

namespace App\Http\Requests;

use App\Enums\ProjectTheme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // todo Для MVP разрешаем всем.
        // В продакшене здесь должна быть проверка Telegram WebApp initData
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name_niche' => ['required', 'string', 'max:255'],
            'services' => ['required', 'string', 'max:1000'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[\+]?[0-9\s\-\(\)]+$/'],
            'messenger' => ['nullable', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'portfolio_link' => ['nullable', 'url', 'max:255'],
            'theme_preference' => ['nullable', 'string', Rule::in(ProjectTheme::values())],
            'telegram_user_id' => ['required', 'integer', 'min:100000'],
            'tg_user_data' => ['nullable', 'array'],
            'tg_user_data.first_name' => ['nullable', 'string', 'max:100'],
            'tg_user_data.last_name' => ['nullable', 'string', 'max:100'],
            'tg_user_data.username' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'name_niche.required' => 'Укажите имя и сферу деятельности',
            'name_niche.max' => 'Имя и сфера не должны превышать 255 символов',

            'services.required' => 'Укажите хотя бы одну услугу',
            'services.max' => 'Описание услуг не должно превышать 1000 символов',

            'phone.required' => 'Укажите телефон для связи',
            'phone.regex' => 'Телефон должен быть в формате +79991234567',
            'phone.max' => 'Телефон не должен превышать 20 символов',

            'city.required' => 'Укажите город',
            'city.max' => 'Название города не должно превышать 100 символов',

            'portfolio_link.url' => 'Ссылка на портфолио должна быть валидным URL',
            'portfolio_link.max' => 'Ссылка не должна превышать 255 символов',

            'theme_preference.in' => 'Выбрана недоступная тема дизайна',

            'telegram_user_id.required' => 'Не удалось определить ваш аккаунт Telegram',
            'telegram_user_id.min' => 'Некорректный идентификатор пользователя',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     * Эти имена Laravel будет подставлять в стандартные сообщения об ошибках
     */
    public function attributes(): array
    {
        return [
            'name_niche' => 'имя и сфера деятельности',
            'services' => 'услуги',
            'phone' => 'телефон',
            'messenger' => 'мессенджер',
            'city' => 'город',
            'portfolio_link' => 'ссылка на портфолио',
            'theme_preference' => 'тема дизайна',
        ];
    }
}
