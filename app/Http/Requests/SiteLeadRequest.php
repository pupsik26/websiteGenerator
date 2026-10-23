<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SiteLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Сайты публичные: заявку может отправить любой посетитель, защита — лимит запросов и honeypot
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[\+]?[0-9\s\-\(\)]+$/'],
            'message' => ['nullable', 'string', 'max:1000'],
            // Согласие на обработку персональных данных (152-ФЗ)
            'consent' => ['accepted'],
            // Honeypot: настоящий посетитель поле не видит и не заполняет
            'website' => ['nullable', 'string'],
        ];
    }

    /**
     * Скрытое поле заполнено — отправил бот
     */
    public function isSpam(): bool
    {
        return filled($this->input('website'));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Укажите ваше имя',
            'name.max' => 'Имя не должно превышать 100 символов',
            'phone.required' => 'Укажите телефон для связи',
            'phone.regex' => 'Телефон должен быть в формате +79991234567',
            'phone.max' => 'Телефон не должен превышать 20 символов',
            'message.max' => 'Сообщение не должно превышать 1000 символов',
            'consent.accepted' => 'Подтвердите согласие на обработку персональных данных',
        ];
    }
}
