<?php

namespace App\Http\Requests;

use App\Enums\SiteTier;
use App\Http\Middleware\ValidateTelegramInitData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Запрос счёта на покупку уровня. Пользователь определяется только по initData.
 */
class InvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // initData уже проверил middleware telegram.initdata
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tier' => ['required', 'string', Rule::in(array_map(
                fn (SiteTier $tier) => $tier->value,
                array_filter(SiteTier::cases(), fn (SiteTier $tier) => $tier->isPaid()),
            ))],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function telegramUser(): array
    {
        return (array) $this->attributes->get(ValidateTelegramInitData::ATTRIBUTE, []);
    }
}
