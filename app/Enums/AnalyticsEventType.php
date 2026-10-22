<?php

namespace App\Enums;

enum AnalyticsEventType: string
{
    case BOT_STARTED = 'bot_started';
    case PROJECT_CREATED = 'project_created';
    case SITE_GENERATED = 'site_generated';
    case GENERATION_FAILED = 'generation_failed';
    case SITE_UPGRADED = 'site_upgraded';

    /**
     * Получить человекочитаемое название
     */
    public function label(): string
    {
        return match ($this) {
            self::BOT_STARTED => 'Запуски бота',
            self::PROJECT_CREATED => 'Созданные сайты',
            self::SITE_GENERATED => 'Сгенерированные сайты',
            self::GENERATION_FAILED => 'Ошибки генерации',
            self::SITE_UPGRADED => 'Улучшенные сайты',
        };
    }
}
