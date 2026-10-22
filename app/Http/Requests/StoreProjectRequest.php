<?php

namespace App\Http\Requests;

use App\DTO\ProjectData;
use App\DTO\TierSettings;
use App\Enums\ProjectTheme;
use App\Enums\SiteBlock;
use App\Enums\SiteTier;
use App\Http\Middleware\ValidateTelegramInitData;
use App\Services\TierService;
use Closure;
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
        $settings = $this->tierSettings();
        $themes = $settings->themes;

        if ($settings->aiTheme) {
            $themes[] = ProjectTheme::AI_CHOICE;
        }

        return [
            'tier' => ['nullable', 'string', Rule::in($this->allowedTierValues())],
            ...$this->baseRules($themes, $settings),
            ...$this->paidRules($settings),
        ];
    }

    /**
     * Максимальный уровень пользователя (по подтверждённому Telegram ID)
     */
    public function userTier(): SiteTier
    {
        return app(TierService::class)->userTierByTelegramId((int) $this->telegramUser()['id']);
    }

    /**
     * Уровень, на котором создаётся сайт: выбранный в форме, если он не выше уровня пользователя,
     * иначе (не выбран или недопустим) максимальный уровень пользователя. Недопустимый выбор
     * дополнительно отклоняет правило tier.
     */
    public function selectedTier(): SiteTier
    {
        $userTier = $this->userTier();
        $requested = SiteTier::tryFrom((string) $this->input('tier'));

        return $requested !== null && $userTier->isAtLeast($requested) ? $requested : $userTier;
    }

    /**
     * Настройки выбранного уровня: по ним строятся темы, платные поля и лимит услуг
     */
    public function tierSettings(): TierSettings
    {
        return app(TierService::class)->settings($this->selectedTier());
    }

    /**
     * Значения уровней, которые пользователь вправе выбрать (не выше своего)
     *
     * @return list<string>
     */
    private function allowedTierValues(): array
    {
        return array_map(
            fn (SiteTier $tier) => $tier->value,
            app(TierService::class)->availableTiers($this->userTier()),
        );
    }

    /**
     * Поля простого уровня (доступны всем)
     *
     * @param  list<string>  $themes
     */
    private function baseRules(array $themes, TierSettings $settings): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'niche' => ['required', 'string', 'max:150'],
            'services' => ['required', 'string', 'max:1000', $this->servicesCountRule($settings->maxServices)],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[\+]?[0-9\s\-\(\)]+$/'],
            // Telegram-ник (@username) или номер телефона для WhatsApp
            'messenger' => ['nullable', 'string', 'max:100', 'regex:/^(@?[A-Za-z][A-Za-z0-9_]{4,31}|\+?[0-9\s\-\(\)]{7,20})$/'],
            'city' => ['required', 'string', 'max:100'],
            'portfolio_link' => ['nullable', 'url:http,https', 'max:255'],
            'theme_preference' => ['nullable', 'string', Rule::in($themes)],
        ];
    }

    /**
     * В поле услуг должна быть хотя бы одна услуга и не больше лимита выбранного уровня
     */
    private function servicesCountRule(int $max): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($max): void {
            $count = count(ProjectData::parseServices((string) $value));

            if ($count === 0) {
                $fail('Укажите хотя бы одну услугу');
            } elseif ($count > $max) {
                $fail("На выбранном уровне можно указать не больше {$max} услуг через запятую");
            }
        };
    }

    /**
     * Необязательные поля платных уровней. На уровне, где блока нет, поле не валидируется
     * и не попадает в validated(), то есть молча отбрасывается.
     */
    private function paidRules(TierSettings $settings): array
    {
        $rules = [];
        $photo = ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('billing.photos.max_file_kb', 8192)];

        if ($settings->tier->isPaid()) {
            $rules['experience_years'] = ['nullable', 'integer', 'min:0', 'max:60'];
        }

        if ($settings->allowsBlock(SiteBlock::PRICES)) {
            $rules['prices'] = ['nullable', 'array', 'max:6'];
            $rules['prices.*.service'] = ['required', 'string', 'max:100'];
            $rules['prices.*.price_from'] = ['required', 'integer', 'min:0', 'max:10000000'];
        }

        if ($settings->allowsBlock(SiteBlock::REVIEWS)) {
            $rules['reviews'] = ['nullable', 'array', 'max:3'];
            $rules['reviews.*.author'] = ['required', 'string', 'max:60'];
            $rules['reviews.*.text'] = ['required', 'string', 'max:500'];
        }

        if ($settings->allowsBlock(SiteBlock::COVERAGE)) {
            $rules['work_schedule'] = ['nullable', 'string', 'max:255'];
            $rules['service_area'] = ['nullable', 'string', 'max:255'];
        }

        if ($settings->allowsPhotos()) {
            $rules['master_photo'] = ['nullable', ...$photo];
            $rules['work_photos'] = ['nullable', 'array', 'max:'.$settings->maxWorkPhotos()];
            $rules['work_photos.*'] = $photo;
        }

        return $rules;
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
            'tier.in' => 'Выбранный уровень сайта вам недоступен',

            'name.required' => 'Укажите ваше имя',
            'name.max' => 'Имя не должно превышать 100 символов',

            'niche.required' => 'Укажите сферу деятельности',
            'niche.max' => 'Сфера деятельности не должна превышать 150 символов',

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

            'experience_years.integer' => 'Стаж указывается целым числом лет',
            'experience_years.max' => 'Стаж не может быть больше 60 лет',

            'prices.max' => 'Можно указать не больше 6 цен',
            'prices.*.service.required' => 'Укажите название услуги для каждой цены',
            'prices.*.service.max' => 'Название услуги в цене не должно превышать 100 символов',
            'prices.*.price_from.required' => 'Укажите цену «от» для каждой услуги',
            'prices.*.price_from.integer' => 'Цена указывается целым числом',

            'reviews.max' => 'Можно указать не больше 3 отзывов',
            'reviews.*.author.required' => 'Укажите имя автора отзыва',
            'reviews.*.text.required' => 'Укажите текст отзыва',
            'reviews.*.text.max' => 'Отзыв не должен превышать 500 символов',

            'work_schedule.max' => 'График работы не должен превышать 255 символов',
            'service_area.max' => 'Район выезда не должен превышать 255 символов',

            'master_photo.image' => 'Фото мастера должно быть изображением (JPG, PNG или WebP)',
            'master_photo.mimes' => 'Фото мастера должно быть в формате JPG, PNG или WebP',
            'master_photo.max' => 'Фото мастера слишком большое',
            'work_photos.max' => 'Можно загрузить не больше :max фото работ',
            'work_photos.*.image' => 'Фото работ должны быть изображениями (JPG, PNG или WebP)',
            'work_photos.*.mimes' => 'Фото работ должны быть в формате JPG, PNG или WebP',
            'work_photos.*.max' => 'Одно из фото работ слишком большое',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     * Эти имена Laravel будет подставлять в стандартные сообщения об ошибках
     */
    public function attributes(): array
    {
        return [
            'tier' => 'уровень сайта',
            'name' => 'имя',
            'niche' => 'сфера деятельности',
            'services' => 'услуги',
            'phone' => 'телефон',
            'messenger' => 'мессенджер',
            'city' => 'город',
            'portfolio_link' => 'ссылка на портфолио',
            'theme_preference' => 'тема дизайна',
            'experience_years' => 'стаж',
            'prices' => 'цены',
            'reviews' => 'отзывы',
            'work_schedule' => 'график работы',
            'service_area' => 'район выезда',
            'master_photo' => 'фото мастера',
            'work_photos' => 'фото работ',
        ];
    }
}
