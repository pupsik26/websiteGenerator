<?php

namespace App\DTO;

readonly class ProjectData
{
    public function __construct(
        public string  $nameNiche,
        public string  $services,
        public string  $phone,
        public ?string $messenger,
        public string  $city,
        public ?string $portfolioLink,
        public ?string $themePreference,
    ) {}

    /**
     * Создать DTO из валидированных данных HTTP-запроса
     */
    public static function fromRequest(array $data): self
    {
        return self::fromArray($data);
    }

    /**
     * Создать DTO из массива данных (например, при чтении raw_data из БД в Job)
     */
    public static function fromArray(array $data): self
    {
        return new self(
            nameNiche: $data['name_niche'],
            services: $data['services'],
            phone: $data['phone'],
            messenger: $data['messenger'] ?? null,
            city: $data['city'],
            portfolioLink: $data['portfolio_link'] ?? null,
            themePreference: $data['theme_preference'] ?? null,
        );
    }

    /**
     * Преобразовать DTO обратно в массив (snake_case) для сохранения в БД
     */
    public function toArray(): array
    {
        return [
            'name_niche' => $this->nameNiche,
            'services' => $this->services,
            'phone' => $this->phone,
            'messenger' => $this->messenger,
            'city' => $this->city,
            'portfolio_link' => $this->portfolioLink,
            'theme_preference' => $this->themePreference,
        ];
    }
}
