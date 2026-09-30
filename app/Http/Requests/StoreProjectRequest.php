<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Для MVP разрешаем всем (позже добавим проверку Telegram initData)
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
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
            'telegram_user_id' => ['required', 'integer'],
            'tg_user_data' => ['nullable', 'array'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name_niche.required' => 'Укажите имя и сферу деятельности',
            'services.required' => 'Укажите хотя бы одну услугу',
            'phone.required' => 'Укажите телефон для связи',
            'phone.regex' => 'Телефон должен быть в формате +79991234567',
            'city.required' => 'Укажите город',
        ];
    }
}
