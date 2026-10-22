<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case ACTIVE = 'active';
    case CANCELED = 'canceled';
    case EXPIRED = 'expired';

    /**
     * Получить человекочитаемое название
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Активна',
            self::CANCELED => 'Отменена',
            self::EXPIRED => 'Истекла',
        };
    }
}
