<?php

namespace App\DTO;

readonly class ProjectData
{
    /**
     * @param  list<array{service: string, price_from: int}>  $prices  Цены «от …» (платные уровни), только по услугам из поля services
     * @param  list<array{author: string, text: string}>  $reviews  Отзывы клиентов (платные уровни)
     */
    public function __construct(
        public string $name,
        public string $niche,
        public string $services,
        public string $phone,
        public ?string $messenger,
        public string $city,
        public ?string $portfolioLink,
        public ?string $themePreference,
        public ?int $experienceYears = null,
        public array $prices = [],
        public array $reviews = [],
        public ?string $workSchedule = null,
        public ?string $serviceArea = null,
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
            services: $data['services'],
            phone: $data['phone'],
            messenger: $data['messenger'] ?? null,
            city: $data['city'],
            portfolioLink: $data['portfolio_link'] ?? null,
            themePreference: $data['theme_preference'] ?? null,
            experienceYears: isset($data['experience_years']) ? (int) $data['experience_years'] : null,
            prices: self::matchPrices((array) ($data['prices'] ?? []), (string) $data['services']),
            reviews: array_values((array) ($data['reviews'] ?? [])),
            workSchedule: $data['work_schedule'] ?? null,
            serviceArea: $data['service_area'] ?? null,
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
            'prices' => $this->prices,
            'reviews' => $this->reviews,
            'work_schedule' => $this->workSchedule,
            'service_area' => $this->serviceArea,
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
     * Услуги из поля формы: через запятую, точку с запятой или с новой строки
     *
     * @return list<string>
     */
    public static function parseServices(string $services): array
    {
        $items = preg_split('/[,;\n]+/', $services) ?: [];

        return array_values(array_filter(array_map('trim', $items), fn (string $item) => $item !== ''));
    }

    /**
     * Цены только для услуг из поля services (без учёта регистра и лишних пробелов), в порядке услуг.
     * Цены на услуги, которых в списке нет, отбрасываются; название берётся из списка услуг.
     *
     * @param  array<int, mixed>  $prices
     * @return list<array{service: string, price_from: int}>
     */
    public static function matchPrices(array $prices, string $services): array
    {
        $byKey = [];

        foreach ($prices as $price) {
            if (is_array($price) && isset($price['service'], $price['price_from']) && is_numeric($price['price_from'])) {
                $byKey[self::serviceKey((string) $price['service'])] ??= (int) $price['price_from'];
            }
        }

        $matched = [];

        foreach (self::parseServices($services) as $service) {
            $key = self::serviceKey($service);

            if (isset($byKey[$key]) && ! isset($matched[$key])) {
                $matched[$key] = ['service' => $service, 'price_from' => $byKey[$key]];
            }
        }

        return array_values($matched);
    }

    private static function serviceKey(string $service): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $service)));
    }
}
