<?php

namespace App\Enums;

enum AnalyticsEventType: string
{
    case BOT_STARTED = 'bot_started';
    case PROJECT_CREATED = 'project_created';
    case SITE_GENERATED = 'site_generated';
    case GENERATION_FAILED = 'generation_failed';
    case SITE_UPGRADED = 'site_upgraded';
    case SITE_DOWNGRADED = 'site_downgraded';
    case PAYMENT_SUCCEEDED = 'payment_succeeded';
    case SUBSCRIPTION_RENEWED = 'subscription_renewed';
    case SUBSCRIPTION_EXPIRED = 'subscription_expired';
    case LEAD_RECEIVED = 'lead_received';
    case DESIGN_PRESET_CHANGED = 'design_preset_changed';
    case FEEDBACK_RECEIVED = 'feedback_received';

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
            self::SITE_DOWNGRADED => 'Сайты с пониженным уровнем',
            self::PAYMENT_SUCCEEDED => 'Оплаты',
            self::SUBSCRIPTION_RENEWED => 'Автопродления подписок',
            self::SUBSCRIPTION_EXPIRED => 'Истёкшие подписки',
            self::LEAD_RECEIVED => 'Заявки с сайтов',
            self::DESIGN_PRESET_CHANGED => 'Смены стиля сайта',
            self::FEEDBACK_RECEIVED => 'Отзывы о сервисе',
        };
    }
}
