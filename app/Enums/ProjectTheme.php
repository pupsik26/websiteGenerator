<?php

namespace App\Enums;

enum ProjectTheme: string
{
    case MIDNIGHT = 'midnight';
    case SUNSET = 'sunset';
    case FOREST = 'forest';
    case LAVENDER = 'lavender';
    case MONO = 'mono';

    /**
     * Получить человекочитаемое название
     */
    public function label(): string
    {
        return match($this) {
            self::MIDNIGHT => 'Полночь (тёмно-синяя)',
            self::SUNSET => 'Закат (тёплая оранжевая)',
            self::FOREST => 'Лес (зелёная)',
            self::LAVENDER => 'Лаванда (фиолетовая)',
            self::MONO => 'Монохром (чёрно-белая)',
        };
    }

    /**
     * Получить основные цвета темы (для CSS)
     */
    public function colors(): array
    {
        return match($this) {
            self::MIDNIGHT => [
                'bg' => '#0f172a',
                'text' => '#f8fafc',
                'accent' => '#3b82f6',
            ],
            self::SUNSET => [
                'bg' => '#fff7ed',
                'text' => '#1c1917',
                'accent' => '#f97316',
            ],
            self::FOREST => [
                'bg' => '#f0fdf4',
                'text' => '#14532d',
                'accent' => '#22c55e',
            ],
            self::LAVENDER => [
                'bg' => '#faf5ff',
                'text' => '#3b0764',
                'accent' => '#a855f7',
            ],
            self::MONO => [
                'bg' => '#ffffff',
                'text' => '#000000',
                'accent' => '#6b7280',
            ],
        };
    }

    /**
     * Для каких сфер подходит эта тема?
     */
    public function suitableFor(): array
    {
        return match($this) {
            self::MIDNIGHT => ['ремонт', 'авто', 'IT', 'техника', 'строительство'],
            self::SUNSET => ['еда', 'праздники', 'дети', 'развлечения', 'туризм'],
            self::FOREST => ['здоровье', 'спорт', 'эко', 'природа', 'фитнес'],
            self::LAVENDER => ['красота', 'творчество', 'премиум', 'мода', 'искусство'],
            self::MONO => ['бизнес', 'консалтинг', 'юрист', 'финансы', 'недвижимость'],
        };
    }

    /**
     * Получить все значения для валидации
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
