<?php

namespace App\Enums;

enum ProjectTheme: string
{
    case MIDNIGHT = 'midnight';
    case SUNSET = 'sunset';
    case FOREST = 'forest';
    case LAVENDER = 'lavender';
    case MONO = 'mono';
    case OCEAN = 'ocean';

    /** Значение theme_preference: тему под нишу подбирает ИИ (только сложный уровень) */
    public const string AI_CHOICE = 'ai';

    /**
     * Получить человекочитаемое название
     */
    public function label(): string
    {
        return match ($this) {
            self::MIDNIGHT => 'Полночь',
            self::SUNSET => 'Закат',
            self::FOREST => 'Лес',
            self::LAVENDER => 'Лаванда',
            self::MONO => 'Монохром',
            self::OCEAN => 'Океан',
        };
    }

    /**
     * Получить основные цвета темы (для CSS)
     */
    public function colors(): array
    {
        return match ($this) {
            self::MIDNIGHT => ['bg' => '#0f172a', 'text' => '#f8fafc', 'accent' => '#3b82f6'],
            self::SUNSET => ['bg' => '#fff7ed', 'text' => '#1c1917', 'accent' => '#f97316'],
            self::FOREST => ['bg' => '#f0fdf4', 'text' => '#14532d', 'accent' => '#22c55e'],
            self::LAVENDER => ['bg' => '#faf5ff', 'text' => '#3b0764', 'accent' => '#a855f7'],
            self::MONO => ['bg' => '#ffffff', 'text' => '#000000', 'accent' => '#6b7280'],
            self::OCEAN => ['bg' => '#f0f9ff', 'text' => '#0c4a6e', 'accent' => '#0ea5e9'],
        };
    }

    /**
     * Для каких сфер подходит эта тема?
     */
    public function suitableFor(): array
    {
        return match ($this) {
            self::MIDNIGHT => ['ремонт', 'авто', 'IT', 'техника'],
            self::SUNSET => ['еда', 'праздники', 'дети', 'туризм'],
            self::FOREST => ['здоровье', 'спорт', 'эко', 'фитнес'],
            self::LAVENDER => ['красота', 'творчество', 'премиум', 'мода'],
            self::MONO => ['бизнес', 'консалтинг', 'юрист', 'финансы'],
            self::OCEAN => ['медицина', 'клининг', 'логистика', 'вода'],
        };
    }

    /**
     * Получить все значения для валидации
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function uiData(): array
    {
        $colors = $this->colors();

        return [
            'label' => $this->label(),
            'gradient' => "linear-gradient(135deg, {$colors['bg']} 40%, {$colors['accent']} 100%)",
            'bg' => $colors['bg'],
            'accent' => $colors['accent'],
        ];
    }
}
