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
    ) {}

    /**
     * Создать DTO из валидированных данных запроса
     */
    public static function fromRequest(array $data): self
    {
        return new self(
            nameNiche: $data['name_niche'],
            services: $data['services'],
            phone: $data['phone'],
            messenger: $data['messenger'] ?? null,
            city: $data['city'],
        );
    }

    /**
     * Преобразовать в массив для сохранения в БД
     */
    public function toArray(): array
    {
        return [
            'name_niche' => $this->nameNiche,
            'services' => $this->services,
            'phone' => $this->phone,
            'messenger' => $this->messenger,
            'city' => $this->city,
        ];
    }
}
