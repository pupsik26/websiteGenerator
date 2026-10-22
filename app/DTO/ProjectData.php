<?php

namespace App\DTO;

readonly class ProjectData
{
    /**
     * @param  list<array{title: string, price_from: int|null}>  $services  Строки услуг: название и необязательная цена «от …»
     * @param  list<array{author: string, text: string}>  $reviews  Отзывы клиентов (платные уровни)
     */
    public function __construct(
        public string $name,
        public string $niche,
        public array $services,
        public string $phone,
        public ?string $messenger,
        public string $city,
        public ?string $portfolioLink,
        public ?string $themePreference,
        public ?int $experienceYears = null,
        public array $reviews = [],
        public ?string $workSchedule = null,
        public ?string $serviceArea = null,
        public ?int $projectsDone = null,
        public ?int $happyClients = null,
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
        [$name, $niche] = self::resolveNameAndNiche($data);

        return new self(
            name: $name,
            niche: $niche,
            services: self::normalizeServices($data['services'] ?? [], $data['prices'] ?? []),
            phone: $data['phone'],
            messenger: $data['messenger'] ?? null,
            city: $data['city'],
            portfolioLink: $data['portfolio_link'] ?? null,
            themePreference: $data['theme_preference'] ?? null,
            experienceYears: isset($data['experience_years']) ? (int) $data['experience_years'] : null,
            reviews: array_values((array) ($data['reviews'] ?? [])),
            workSchedule: $data['work_schedule'] ?? null,
            serviceArea: $data['service_area'] ?? null,
            projectsDone: isset($data['projects_done']) ? (int) $data['projects_done'] : null,
            happyClients: isset($data['happy_clients']) ? (int) $data['happy_clients'] : null,
        );
    }

    /**
     * Преобразовать DTO обратно в массив (snake_case) для сохранения в БД
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'niche' => $this->niche,
            'services' => $this->services,
            'phone' => $this->phone,
            'messenger' => $this->messenger,
            'city' => $this->city,
            'portfolio_link' => $this->portfolioLink,
            'theme_preference' => $this->themePreference,
            'experience_years' => $this->experienceYears,
            'reviews' => $this->reviews,
            'work_schedule' => $this->workSchedule,
            'service_area' => $this->serviceArea,
            'projects_done' => $this->projectsDone,
            'happy_clients' => $this->happyClients,
        ];
    }

    /**
     * Имя и сфера деятельности. Старые проекты хранят одно поле name_niche («Иван, ремонт»):
     * делим его по первой запятой (или тире), а если разделителя нет, всё считаем именем.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string}
     */
    public static function resolveNameAndNiche(array $data): array
    {
        if (isset($data['name']) || isset($data['niche'])) {
            return [trim((string) ($data['name'] ?? '')), trim((string) ($data['niche'] ?? ''))];
        }

        $parts = preg_split('/\s*(?:,|\s[—–-]\s)\s*/u', trim((string) ($data['name_niche'] ?? '')), 2) ?: [];

        return [trim((string) ($parts[0] ?? '')), trim((string) ($parts[1] ?? ''))];
    }

    /**
     * Строки услуг в едином виде. Новый формат: список [{title, price_from?}] (строка списка может быть и просто
     * названием). Старые проекты хранят услуги строкой через запятую, а цены отдельным списком
     * [{service, price_from}] в raw_data['prices']: цены привязываются к услугам по названию.
     *
     * @param  array<int, mixed>|string  $services
     * @param  array<int, mixed>  $legacyPrices
     * @return list<array{title: string, price_from: int|null}>
     */
    public static function normalizeServices(array|string $services, array $legacyPrices = []): array
    {
        if (is_string($services)) {
            $priceByKey = [];

            foreach ($legacyPrices as $price) {
                if (is_array($price) && isset($price['service'], $price['price_from']) && is_numeric($price['price_from'])) {
                    $priceByKey[self::serviceKey((string) $price['service'])] ??= (int) $price['price_from'];
                }
            }

            return array_map(
                fn (string $title) => ['title' => $title, 'price_from' => $priceByKey[self::serviceKey($title)] ?? null],
                self::parseServices($services),
            );
        }

        $rows = [];

        foreach ($services as $service) {
            $title = trim((string) (is_array($service) ? ($service['title'] ?? '') : $service));

            if ($title === '') {
                continue;
            }

            $price = is_array($service) ? ($service['price_from'] ?? null) : null;
            $rows[] = ['title' => $title, 'price_from' => is_numeric($price) ? (int) $price : null];
        }

        return $rows;
    }

    /**
     * Названия услуг по порядку
     *
     * @return list<string>
     */
    public function serviceTitles(): array
    {
        return array_column($this->services, 'title');
    }

    /**
     * Услуги из старой строки через запятую, точку с запятой или с новой строки
     *
     * @return list<string>
     */
    public static function parseServices(string $services): array
    {
        $items = preg_split('/[,;\n]+/', $services) ?: [];

        return array_values(array_filter(array_map('trim', $items), fn (string $item) => $item !== ''));
    }

    private static function serviceKey(string $service): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $service)));
    }
}
