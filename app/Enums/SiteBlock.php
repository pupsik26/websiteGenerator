<?php

namespace App\Enums;

/**
 * Блоки сайта из библиотеки. Свободный HTML от ИИ не используется: ИИ выбирает только блоки и их варианты.
 */
enum SiteBlock: string
{
    case HERO = 'hero';
    case SERVICES = 'services';
    case ABOUT = 'about';
    case STATS = 'stats';
    case ADVANTAGES = 'advantages';
    case OFFER = 'offer';
    case PRICES = 'prices';
    case REVIEWS = 'reviews';
    case PROCESS = 'process';
    case FAQ = 'faq';
    case GUARANTEES = 'guarantees';
    case GALLERY = 'gallery';
    case COVERAGE = 'coverage';
    case LEAD = 'lead';
    case CONTACTS = 'contacts';

    /** Вариант вёрстки по умолчанию (единственный на простом уровне) */
    public const string DEFAULT_VARIANT = 'a';

    /**
     * Допустимые варианты вёрстки блока
     *
     * @return list<string>
     */
    public function variants(): array
    {
        return match ($this) {
            self::HERO => ['a', 'b', 'c', 'd', 'e'],
            self::GALLERY => ['a', 'b', 'c'],
            self::SERVICES, self::ABOUT, self::PRICES, self::REVIEWS, self::PROCESS => ['a', 'b', 'c'],
            self::STATS, self::ADVANTAGES, self::OFFER, self::FAQ, self::GUARANTEES, self::COVERAGE, self::LEAD, self::CONTACTS => ['a'],
        };
    }

    /**
     * Варианты, доступные только на тарифе Pro (флаг premium_variants в config/billing.php)
     *
     * @return list<string>
     */
    public function premiumVariants(): array
    {
        return match ($this) {
            self::HERO => ['d', 'e'],
            self::GALLERY, self::SERVICES, self::ABOUT, self::PRICES, self::REVIEWS, self::PROCESS => ['c'],
            default => [],
        };
    }

    /**
     * Блок ставится системой (перед контактами), а не выбирается ИИ в layout
     */
    public function isPlacedBySystem(): bool
    {
        return $this === self::LEAD;
    }

    /**
     * Блоки, доступные на любом уровне. Остальные включаются флагами config/billing.php (tiers.*.blocks)
     */
    public function isCore(): bool
    {
        return in_array($this, [self::HERO, self::SERVICES, self::ABOUT, self::CONTACTS], true);
    }

    /**
     * Текст блока пишет ИИ (иначе данные берутся только из формы)
     */
    public function isWrittenByAi(): bool
    {
        return in_array($this, [self::HERO, self::SERVICES, self::ABOUT, self::PROCESS, self::FAQ, self::ADVANTAGES, self::GUARANTEES, self::OFFER], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Все допустимые значения layout вида "hero-b"
     *
     * @return list<string>
     */
    public static function layoutKeys(): array
    {
        $keys = [];
        foreach (self::cases() as $block) {
            if ($block->isPlacedBySystem()) {
                continue;
            }

            foreach ($block->variants() as $variant) {
                $keys[] = $block->value.'-'.$variant;
            }
        }

        return $keys;
    }
}
