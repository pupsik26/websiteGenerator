<?php

namespace App\Enums;

use RuntimeException;

/**
 * Иконки Lucide (ISC), SVG-файлы лежат в resources/svg/lucide.
 * Ключ иконки услуги ИИ выбирает из serviceKeys(); остальные иконки служебные, для интерфейса сайта.
 */
enum SiteIcon: string
{
    case WRENCH = 'wrench';
    case HAMMER = 'hammer';
    case PAINTBRUSH = 'paintbrush';
    case PAINT_ROLLER = 'paint-roller';
    case BRUSH_CLEANING = 'brush-cleaning';
    case SPARKLES = 'sparkles';
    case SCISSORS = 'scissors';
    case CAR = 'car';
    case TRUCK = 'truck';
    case ZAP = 'zap';
    case PLUG = 'plug';
    case DROPLETS = 'droplets';
    case FLAME = 'flame';
    case THERMOMETER_SNOWFLAKE = 'thermometer-snowflake';
    case KEY_ROUND = 'key-round';
    case SHIELD_CHECK = 'shield-check';
    case HOUSE = 'house';
    case HARD_HAT = 'hard-hat';
    case RULER = 'ruler';
    case SOFA = 'sofa';
    case HEART_PULSE = 'heart-pulse';
    case STETHOSCOPE = 'stethoscope';
    case DUMBBELL = 'dumbbell';
    case GRADUATION_CAP = 'graduation-cap';
    case CAMERA = 'camera';
    case MUSIC = 'music';
    case UTENSILS_CROSSED = 'utensils-crossed';
    case CAKE = 'cake';
    case BABY = 'baby';
    case PAW_PRINT = 'paw-print';
    case LEAF = 'leaf';
    case FLOWER_2 = 'flower-2';
    case SHIRT = 'shirt';
    case LAPTOP = 'laptop';
    case SMARTPHONE = 'smartphone';
    case PACKAGE = 'package';
    case CLOCK = 'clock';
    case BRIEFCASE = 'briefcase';
    case SCALE = 'scale';
    case CALCULATOR = 'calculator';
    case FILE_TEXT = 'file-text';
    case HAND_HEART = 'hand-heart';
    case PALETTE = 'palette';
    case BATH = 'bath';
    case WIND = 'wind';
    case LIGHTBULB = 'lightbulb';
    case TREE_PINE = 'tree-pine';
    case DRILL = 'drill';
    case SQUARE_PEN = 'square-pen';
    case STAR = 'star';
    case CIRCLE_CHECK = 'circle-check';
    case PHONE = 'phone';
    case MESSAGE_CIRCLE = 'message-circle';
    case FOLDER = 'folder';
    case MAP_PIN = 'map-pin';
    case CHEVRON_LEFT = 'chevron-left';
    case CHEVRON_RIGHT = 'chevron-right';
    case SEND = 'send';

    /**
     * Иконка для услуг, если ИИ вернул неизвестный ключ
     */
    public static function default(): self
    {
        return self::CIRCLE_CHECK;
    }

    /**
     * Иконка услуги по ключу от ИИ; неизвестный ключ и служебные иконки заменяются иконкой по умолчанию
     */
    public static function fromServiceKey(string $key): self
    {
        $icon = self::tryFrom(strtolower(trim($key)));

        return $icon !== null && $icon->isForServices() ? $icon : self::default();
    }

    /**
     * Служебные иконки интерфейса сайта не предлагаются ИИ для услуг
     */
    public function isForServices(): bool
    {
        return ! in_array($this, [self::PHONE, self::MESSAGE_CIRCLE, self::FOLDER, self::MAP_PIN, self::CHEVRON_LEFT, self::CHEVRON_RIGHT, self::SEND], true);
    }

    /**
     * Ключи, из которых ИИ выбирает иконку услуги
     *
     * @return list<string>
     */
    public static function serviceKeys(): array
    {
        $keys = [];
        foreach (self::cases() as $icon) {
            if ($icon->isForServices()) {
                $keys[] = $icon->value;
            }
        }

        return $keys;
    }

    /**
     * SVG для встраивания в HTML (цвет currentColor, без внешних загрузок)
     */
    public function svg(): string
    {
        $path = resource_path("svg/lucide/{$this->value}.svg");
        $svg = @file_get_contents($path);

        if ($svg === false) {
            throw new RuntimeException("Не найден файл иконки: {$path}");
        }

        $svg = (string) preg_replace('/<!--.*?-->\s*/s', '', $svg);
        $svg = (string) preg_replace('/\s+(?:class|width|height)="[^"]*"/', '', $svg);

        return trim(str_replace('<svg', '<svg class="icon" data-icon="'.$this->value.'" width="24" height="24" aria-hidden="true" focusable="false"', $svg));
    }
}
