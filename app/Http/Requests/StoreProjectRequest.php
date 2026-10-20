<?php

namespace App\Http\Requests;

use App\Enums\ProjectTheme;
use App\Http\Middleware\ValidateTelegramInitData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // на middleware \App\Http\Middleware\ValidateTelegramInitData уже чекаем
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
            // Telegram-ник (@username) или номер телефона для WhatsApp
            'messenger' => ['nullable', 'string', 'max:100', 'regex:/^(@?[A-Za-z][A-Za-z0-9_]{4,31}|\+?[0-9\s\-\(\)]{7,20})$/'],
            'city' => ['required', 'string', 'max:100'],
            'portfolio_link' => ['nullable', 'url:http,https', 'max:255'],
            'theme_preference' => ['nullable', 'string', Rule::in(ProjectTheme::values())],
        ];
    }

    /**
     * Пользователь Telegram из проверенного initData (кладёт middleware ValidateTelegramInitData).
     * Никогда не берите ID пользователя из тела запроса — его может подделать клиент.
     *
     * @return array{id: int, first_name?: string, last_name?: string, username?: string}
     */
    public function telegramUser(): array
    {
        return (array) $this->attributes->get(ValidateTelegramInitData::ATTRIBUTE, []);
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

            'messenger.regex' => 'Укажите Telegram-ник (@username) или номер телефона',

            'portfolio_link.url' => 'Ссылка на портфолио должна начинаться с http:// или https://',
            'portfolio_link.max' => 'Ссылка не должна превышать 255 символов',

            'theme_preference.in' => 'Выбрана недоступная тема дизайна',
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
