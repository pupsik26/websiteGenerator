<?php

namespace App\DTO;

use App\Enums\SiteBlock;
use App\Enums\SiteTier;

/**
 * Параметры уровня из config/billing.php. Собирается в TierService::settings().
 */
readonly class TierSettings
{
    /**
     * @param  list<string>  $themes  Доступные темы (значения ProjectTheme)
     * @param  array<string, bool>  $blocks  Флаги платных блоков (ключ — значение SiteBlock)
     */
    public function __construct(
        public SiteTier $tier,
        public int $price = 0,
        public int $maxSites = 1,
        public int $maxRegenerations = 1,
        public string $aiModel = 'yandexgpt-lite',
        public int $aiTimeout = 60,
        public int $aiMaxTokens = 2000,
        public array $themes = [],
        public bool $aiTheme = false,
        public int $maxPhotos = 0,
        public int $maxServices = 4,
        public bool $variants = false,
        public bool $seo = false,
        public array $blocks = [],
        public bool $premiumVariants = false,
        public bool $designPresets = false,
        public bool $proDesign = false,
    ) {}

    /**
     * Доступен ли блок на этом уровне
     */
    public function allowsBlock(SiteBlock $block): bool
    {
        return $block->isCore() || ($this->blocks[$block->value] ?? false);
    }

    /**
     * Доступен ли вариант вёрстки блока. Без флага variants всегда только вариант по умолчанию,
     * премиум-варианты (hero-d, gallery-c) требуют флага premium_variants.
     */
    public function allowsVariant(SiteBlock $block, string $variant): bool
    {
        if (! $this->variants) {
            return $variant === SiteBlock::DEFAULT_VARIANT;
        }

        if (in_array($variant, $block->premiumVariants(), true)) {
            return $this->premiumVariants;
        }

        return in_array($variant, $block->variants(), true);
    }

    /**
     * Сколько фото работ можно загрузить (одно фото из лимита — фото мастера)
     */
    public function maxWorkPhotos(): int
    {
        return max($this->maxPhotos - 1, 0);
    }

    public function allowsPhotos(): bool
    {
        return $this->maxPhotos > 0;
    }
}
