<?php

namespace App\Models;

use App\DTO\DesignPreset;
use App\DTO\ProjectData;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteBlock;
use App\Enums\SiteTier;
use App\Services\DesignPresetService;
use App\Services\TierService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * @property array<string, mixed> $raw_data Данные формы
 * @property array<string, mixed>|null $ai_content Контент от ИИ
 * @property list<string> $layout
 * @property ProjectStatus $status
 * @property string|null $design_preset Ключ дизайн-пресета (тариф Pro)
 * @property SiteTier $tier
 * @property int $regenerations_count
 * @property array{master?: string|null, works?: list<string>}|null $photos
 * @property-read string $url
 */
class Project extends Model
{
    use HasFactory;

    /** Значения по умолчанию совпадают с колонками БД */
    protected $attributes = [
        'tier' => 'basic',
        'regenerations_count' => 0,
    ];

    protected $fillable = [
        'user_id',
        'slug',
        'raw_data',
        'ai_content',
        'theme',
        'design_preset',
        'layout',
        'status',
        'generation_error',
        'tier',
        'regenerations_count',
        'photos',
    ];

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
            'ai_content' => 'array',
            'layout' => 'array',
            'tier' => SiteTier::class,
            'photos' => 'array',
            'status' => ProjectStatus::class,
            'theme' => ProjectTheme::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function businessCard(): HasOne
    {
        return $this->hasOne(BusinessCard::class);
    }

    /**
     * ✅ Современный синтаксис аксессора (Laravel 9+)
     * Позволяет обращаться к $project->url как к обычному свойству
     */
    protected function url(): Attribute
    {
        return Attribute::make(
            get: fn () => url("/site/{$this->slug}"),
        );
    }

    /** Видимый уровень, вычисленный для этого экземпляра модели (за один запрос он не меняется) */
    private ?SiteTier $visibleTierMemo = null;

    /** Порядок блоков по умолчанию */
    public const array SECTIONS = ['hero', 'services', 'about', 'contacts'];

    /**
     * Уровень, на котором сайт видит посетитель: min(уровень проекта, уровень владельца).
     * Не хранится: при окончании и продлении подписки сайт переключается сам.
     */
    public function visibleTier(): SiteTier
    {
        return $this->visibleTierMemo ??= app(TierService::class)->visibleTier($this);
    }

    /**
     * Дизайн-пресет, который видит посетитель: только если видимый уровень разрешает пресеты и ключ есть в конфиге.
     * Иначе null, и сайт показывается в обычной теме (fallback_theme пресета записана в theme при генерации).
     */
    public function designPreset(): ?DesignPreset
    {
        if (! $this->design_preset || ! app(TierService::class)->settings($this->visibleTier())->designPresets) {
            return null;
        }

        return app(DesignPresetService::class)->find($this->design_preset);
    }

    /**
     * Пресет с эксклюзивным оформлением Pro (декор, композиция по паттерну, иллюстрация, шапка):
     * только если видимый уровень даёт флаг pro_design. Иначе null, и сайт оформляется одним пресетом или темой.
     */
    public function proDesignPreset(): ?DesignPreset
    {
        $preset = $this->designPreset();

        return $preset && app(TierService::class)->settings($this->visibleTier())->proDesign ? $preset : null;
    }

    /**
     * Имя владельца. Для старых проектов (поле name_niche) берётся из разбора старого значения.
     */
    public function ownerName(): string
    {
        return ProjectData::resolveNameAndNiche($this->raw_data)[0];
    }

    /**
     * Сфера деятельности; у старых проектов без разделителя пустая
     */
    public function niche(): string
    {
        return ProjectData::resolveNameAndNiche($this->raw_data)[1];
    }

    /**
     * Монограмма из первых букв имени (до двух): «Анна Соколова» → «АС», «Автосервис «Поршень»» → «АП»
     */
    public function monogram(): string
    {
        $words = preg_split('/\s+/u', trim((string) preg_replace('/[^\p{L}\s]/u', '', $this->ownerName() ?: $this->slug))) ?: [];
        $letters = array_map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)), array_filter($words));

        return implode('', array_slice($letters, 0, 2)) ?: '•';
    }

    /**
     * Favicon из монограммы в цветах пресета (data URI SVG); null, если у сайта нет оформления Pro
     */
    public function monogramFavicon(): ?string
    {
        $preset = $this->proDesignPreset();

        if ($preset === null) {
            return null;
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" rx="16" fill="'.$preset->colors['accent'].'"/>'
            .'<text x="32" y="42" text-anchor="middle" font-family="Arial, sans-serif" font-size="26" font-weight="700" fill="'.$preset->colors['on_accent'].'">'
            .htmlspecialchars($this->monogram(), ENT_XML1).'</text></svg>';

        return 'data:image/svg+xml,'.rawurlencode($svg);
    }

    /**
     * Имя и сфера одной строкой («Иван, ремонт стиральных машин») для заголовков и alt
     */
    public function displayName(): string
    {
        return implode(', ', array_filter([$this->ownerName(), $this->niche()], fn (string $part) => $part !== ''));
    }

    /**
     * Нужна ли плашка «Сайт сделан в …» (только на простом видимом уровне)
     */
    public function showsWatermark(): bool
    {
        return $this->visibleTier() === SiteTier::BASIC;
    }

    /**
     * Блоки сайта в порядке из layout, готовые к выводу в шаблоне.
     * Вариант "hero-b" разбирается в name = hero, variant = b (без варианта и неизвестный вариант — "a").
     * На простом видимом уровне вариант всегда "a". Отбрасываются неизвестные блоки, блоки, не доступные на
     * видимом уровне, и блоки без данных. Блоки с данными, которых нет в layout, добавляются перед контактами.
     * Контакты выводятся всегда и стоят последними.
     * На Pro с пресетом (pro_design) порядок и варианты берутся из паттерна пресета, а не из layout от ИИ.
     *
     * @return list<array{name: string, variant: string}>
     */
    public function sections(): array
    {
        $settings = app(TierService::class)->settings($this->visibleTier());
        $sections = [];
        $preset = $this->proDesignPreset();
        $layout = $preset && $preset->pattern !== [] ? $this->patternLayout($preset->pattern) : ($this->layout ?: self::SECTIONS);

        foreach ((array) $layout as $entry) {
            [$name, $variant] = array_pad(explode('-', (string) $entry, 2), 2, null);
            $block = SiteBlock::tryFrom($name);

            if (! $block || $block === SiteBlock::CONTACTS || $block->isPlacedBySystem() || isset($sections[$block->value])
                || ! $settings->allowsBlock($block) || ! $this->hasBlockData($block)) {
                continue;
            }

            $sections[$block->value] = [
                'name' => $block->value,
                'variant' => $settings->allowsVariant($block, (string) $variant)
                    ? (string) $variant
                    : SiteBlock::DEFAULT_VARIANT,
            ];
        }

        foreach (SiteBlock::cases() as $block) {
            if ($block->isCore() || isset($sections[$block->value])
                || ! $settings->allowsBlock($block) || ! $this->hasBlockData($block)) {
                continue;
            }

            $sections[$block->value] = ['name' => $block->value, 'variant' => SiteBlock::DEFAULT_VARIANT];
        }

        // На сложном уровне галерея всегда карусель, независимо от выбора ИИ
        if (isset($sections[SiteBlock::GALLERY->value]) && $settings->premiumVariants) {
            $sections[SiteBlock::GALLERY->value]['variant'] = 'c';
        }

        // Форма заявки ставится системой прямо перед контактами
        if ($settings->allowsBlock(SiteBlock::LEAD)) {
            $sections[SiteBlock::LEAD->value] = ['name' => SiteBlock::LEAD->value, 'variant' => SiteBlock::DEFAULT_VARIANT];
        }

        $sections[SiteBlock::CONTACTS->value] = ['name' => SiteBlock::CONTACTS->value, 'variant' => SiteBlock::DEFAULT_VARIANT];

        return array_values($sections);
    }

    /**
     * Layout по паттерну пресета: блоки в порядке паттерна, вариант каждого выбирается из списка паттерна
     * по ID проекта. Выбор стабилен для сайта, но у сайтов одной ниши получаются разные варианты.
     *
     * @param  array<string, list<string>>  $pattern
     * @return list<string>
     */
    private function patternLayout(array $pattern): array
    {
        $layout = [];

        foreach ($pattern as $block => $variants) {
            $index = $variants === [] ? 0 : crc32($this->id.'-'.$block) % count($variants);
            $layout[] = $block.'-'.($variants[$index] ?? SiteBlock::DEFAULT_VARIANT);
        }

        return $layout;
    }

    /**
     * Есть ли у блока данные для вывода. Цены, отзывы, график и район, фото — только из формы;
     * «как я работаю» и FAQ — от ИИ.
     */
    public function hasBlockData(SiteBlock $block): bool
    {
        return match ($block) {
            SiteBlock::STATS => count($this->statsItems()) >= 2,
            SiteBlock::PRICES => $this->prices() !== [],
            SiteBlock::REVIEWS => $this->reviews() !== [],
            SiteBlock::PROCESS => $this->processSteps() !== [],
            SiteBlock::FAQ => $this->faq() !== [],
            SiteBlock::ADVANTAGES => $this->advantages() !== [],
            SiteBlock::GUARANTEES => $this->guarantees() !== [],
            SiteBlock::OFFER => $this->offer() !== null,
            SiteBlock::GALLERY => $this->workPhotoUrls() !== [],
            SiteBlock::COVERAGE => filled($this->raw_data['work_schedule'] ?? null) || filled($this->raw_data['service_area'] ?? null),
            default => true,
        };
    }

    /**
     * Услуги для вывода: не больше, чем разрешает видимый уровень (max_services в config/billing.php)
     *
     * @return list<array{title: string, description: string, icon: string}>
     */
    public function visibleServices(): array
    {
        $limit = app(TierService::class)->settings($this->visibleTier())->maxServices;

        return array_slice(array_values((array) ($this->ai_content['services'] ?? [])), 0, $limit);
    }

    /**
     * Строки услуг из формы: новый формат [{title, price_from}] и старый (строка через запятую
     * плюс отдельный список цен в raw_data['prices'])
     *
     * @return list<array{title: string, price_from: int|null}>
     */
    public function serviceRows(): array
    {
        return ProjectData::normalizeServices(
            $this->raw_data['services'] ?? [],
            (array) ($this->raw_data['prices'] ?? []),
        );
    }

    /**
     * Цены «от …» из тех же строк услуг; учитываются только услуги, которые помещаются в лимит видимого уровня
     *
     * @return list<array{service: string, price_from: int}>
     */
    public function prices(): array
    {
        $limit = app(TierService::class)->settings($this->visibleTier())->maxServices;
        $prices = [];

        foreach (array_slice($this->serviceRows(), 0, $limit) as $row) {
            if ($row['price_from'] !== null) {
                $prices[] = ['service' => $row['title'], 'price_from' => $row['price_from']];
            }
        }

        return $prices;
    }

    /**
     * Отзывы из формы
     *
     * @return list<array{author: string, text: string}>
     */
    public function reviews(): array
    {
        return array_values(array_filter((array) ($this->raw_data['reviews'] ?? []), 'is_array'));
    }

    /**
     * Шаги блока «Как я работаю» (пишет ИИ)
     *
     * @return list<array{title: string, text: string}>
     */
    public function processSteps(): array
    {
        return array_values((array) ($this->ai_content['process']['steps'] ?? []));
    }

    /**
     * Вопросы и ответы (пишет ИИ)
     *
     * @return list<array{question: string, answer: string}>
     */
    public function faq(): array
    {
        return array_values((array) ($this->ai_content['faq'] ?? []));
    }

    /**
     * «Почему выбирают меня» (пишет ИИ, тариф Pro)
     *
     * @return list<array{title: string, text: string}>
     */
    public function advantages(): array
    {
        return array_values((array) ($this->ai_content['advantages']['items'] ?? []));
    }

    /**
     * Гарантии (пишет ИИ, тариф Pro)
     *
     * @return list<array{title: string, text: string}>
     */
    public function guarantees(): array
    {
        return array_values((array) ($this->ai_content['guarantees']['items'] ?? []));
    }

    /**
     * Оффер для первого обращения (пишет ИИ, тариф Pro); null, если ИИ его не прислал
     *
     * @return array{title: string, text: string}|null
     */
    public function offer(): ?array
    {
        $offer = $this->ai_content['offer'] ?? null;

        return is_array($offer) && filled($offer['title'] ?? null) && filled($offer['text'] ?? null)
            ? ['title' => (string) $offer['title'], 'text' => (string) $offer['text']]
            : null;
    }

    /**
     * Стаж в годах; null — не указан или не доступен на видимом уровне
     */
    public function experienceYears(): ?int
    {
        $years = $this->raw_data['experience_years'] ?? null;

        if (! is_numeric($years) || (int) $years <= 0 || ! $this->visibleTier()->isPaid()) {
            return null;
        }

        return (int) $years;
    }

    /**
     * Стаж словами с правильным склонением: «1 год», «3 года», «12 лет»
     */
    public function experienceLabel(): ?string
    {
        $years = $this->experienceYears();

        if ($years === null) {
            return null;
        }

        $lastTwo = $years % 100;
        $last = $years % 10;
        $word = match (true) {
            $lastTwo >= 11 && $lastTwo <= 14 => 'лет',
            $last === 1 => 'год',
            $last >= 2 && $last <= 4 => 'года',
            default => 'лет',
        };

        return "{$years} {$word}";
    }

    /**
     * Крупные цифры блока «Счётчики»: стаж и необязательные «Выполнено проектов» и «Довольных клиентов».
     * Только числа из формы, ИИ их не пишет. Пусто, если блок недоступен на видимом уровне.
     *
     * @return list<array{value: int, label: string}>
     */
    public function statsItems(): array
    {
        if (! app(TierService::class)->settings($this->visibleTier())->allowsBlock(SiteBlock::STATS)) {
            return [];
        }

        $items = [];
        $years = $this->experienceYears();

        if ($years !== null) {
            $items[] = ['value' => $years, 'label' => self::pluralWord($years, 'год опыта', 'года опыта', 'лет опыта')];
        }

        $done = $this->statNumber('projects_done');

        if ($done !== null) {
            $items[] = ['value' => $done, 'label' => self::pluralWord($done, 'выполненный проект', 'выполненных проекта', 'выполненных проектов')];
        }

        $clients = $this->statNumber('happy_clients');

        if ($clients !== null) {
            $items[] = ['value' => $clients, 'label' => self::pluralWord($clients, 'довольный клиент', 'довольных клиента', 'довольных клиентов')];
        }

        return $items;
    }

    private function statNumber(string $key): ?int
    {
        $value = $this->raw_data[$key] ?? null;

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * Форма слова по числу: 1 год, 3 года, 12 лет
     */
    private static function pluralWord(int $count, string $one, string $few, string $many): string
    {
        $lastTwo = $count % 100;
        $last = $count % 10;

        return match (true) {
            $lastTwo >= 11 && $lastTwo <= 14 => $many,
            $last === 1 => $one,
            $last >= 2 && $last <= 4 => $few,
            default => $many,
        };
    }

    /**
     * Цена «от …» для вывода на сайте; 0 — «Бесплатно»
     */
    public function formatPrice(int $price): string
    {
        return $price === 0 ? 'Бесплатно' : "от\u{00A0}".number_format($price, 0, ',', "\u{00A0}")."\u{00A0}₽";
    }

    /**
     * Ссылка на фото мастера; null — фото нет или оно не доступно на видимом уровне
     */
    public function masterPhotoUrl(): ?string
    {
        $path = $this->photos['master'] ?? null;

        if (! is_string($path) || $path === '' || ! $this->visibleTier()->isPaid()) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * Ссылки на фото работ: не больше, чем разрешает видимый уровень; пусто, если фото нет или они не доступны
     *
     * @return list<string>
     */
    public function workPhotoUrls(): array
    {
        if (! $this->visibleTier()->isPaid()) {
            return [];
        }

        $limit = app(TierService::class)->settings($this->visibleTier())->maxWorkPhotos();
        $paths = array_values(array_filter((array) ($this->photos['works'] ?? []), 'is_string'));

        return array_map(
            fn (string $path) => Storage::disk('public')->url($path),
            array_slice($paths, 0, $limit),
        );
    }

    /**
     * Нужны ли og-теги: SEO-мета доступна только на уровне с флагом seo (сложный)
     */
    public function hasSeoMeta(): bool
    {
        return app(TierService::class)->settings($this->visibleTier())->seo;
    }

    /**
     * Можно ли индексировать сайт: уровень даёт SEO и индексация включена глобально (app.sites_indexing).
     * SEO-заголовок и описание выводятся и при выключенной индексации.
     */
    public function isIndexable(): bool
    {
        return $this->hasSeoMeta() && (bool) config('app.sites_indexing');
    }

    /**
     * Заголовок страницы: SEO-title от ИИ на сложном видимом уровне, иначе по имени и сфере
     */
    public function seoTitle(): string
    {
        $title = $this->visibleTier() === SiteTier::PREMIUM ? ($this->ai_content['seo']['title'] ?? null) : null;

        return is_string($title) && trim($title) !== ''
            ? trim($title)
            : $this->displayName().' | Официальный сайт';
    }

    /**
     * Описание страницы: SEO-description от ИИ на сложном видимом уровне, иначе подзаголовок hero
     */
    public function seoDescription(): string
    {
        $description = $this->visibleTier() === SiteTier::PREMIUM ? ($this->ai_content['seo']['description'] ?? null) : null;

        if (! is_string($description) || trim($description) === '') {
            $description = $this->ai_content['hero']['subheadline'] ?? '';
        }

        return trim((string) $description);
    }

    /**
     * Ссылка tel: без пробелов, скобок и дефисов
     */
    protected function phoneUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => 'tel:'.preg_replace('/[^\d+]/', '', (string) ($this->raw_data['phone'] ?? '')),
        );
    }

    /**
     * Ссылка на мессенджер: Telegram-ник → t.me, номер телефона → WhatsApp (wa.me).
     * null — если ссылку построить нельзя (тогда выводим просто текст).
     */
    protected function messengerUrl(): Attribute
    {
        return Attribute::make(get: function (): ?string {
            $messenger = trim((string) ($this->raw_data['messenger'] ?? ''));

            if (preg_match('/^@?([A-Za-z][A-Za-z0-9_]{4,31})$/', $messenger, $m)) {
                return 'https://t.me/'.$m[1];
            }

            $digits = preg_replace('/\D+/', '', $messenger);

            // Российский номер с 8 в начале → международный формат с 7
            if (strlen($digits) === 11 && str_starts_with($digits, '8')) {
                $digits = '7'.substr($digits, 1);
            }

            if (strlen($digits) >= 10 && strlen($digits) <= 15) {
                return 'https://wa.me/'.$digits;
            }

            return null;
        });
    }

    /**
     * ✅ Строгая типизация Builder для автодополнения в IDE
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ProjectStatus::PENDING);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', ProjectStatus::COMPLETED);
    }

    public function scopeNotFailed(Builder $query): Builder
    {
        return $query->where('status', '!=', ProjectStatus::FAILED);
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', ProjectStatus::FAILED);
    }

    /**
     * Хелпер-методы для чистой логики в Blade и контроллерах
     */
    public function isCompleted(): bool
    {
        return $this->status === ProjectStatus::COMPLETED;
    }

    public function isGenerating(): bool
    {
        return $this->status === ProjectStatus::GENERATING;
    }

    public function isFailed(): bool
    {
        return $this->status === ProjectStatus::FAILED;
    }
}
