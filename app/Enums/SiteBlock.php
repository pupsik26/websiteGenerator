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
    case PRICES = 'prices';
    case REVIEWS = 'reviews';
    case PROCESS = 'process';
    case FAQ = 'faq';
    case GALLERY = 'gallery';
    case COVERAGE = 'coverage';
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
            self::HERO => ['a', 'b', 'c'],
            self::SERVICES, self::ABOUT, self::PRICES, self::REVIEWS, self::PROCESS, self::GALLERY => ['a', 'b'],
            self::FAQ, self::COVERAGE, self::CONTACTS => ['a'],
        };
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
        return in_array($this, [self::HERO, self::SERVICES, self::ABOUT, self::PROCESS, self::FAQ], true);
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
            foreach ($block->variants() as $variant) {
                $keys[] = $block->value.'-'.$variant;
            }
        }

        return $keys;
    }
}
