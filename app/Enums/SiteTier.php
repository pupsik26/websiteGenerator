<?php

namespace App\Enums;

enum SiteTier: string
{
    case BASIC = 'basic';
    case STANDARD = 'standard';
    case PREMIUM = 'premium';

    /**
     * Получить человекочитаемое название
     */
    public function label(): string
    {
        return match ($this) {
            self::BASIC => 'Простой',
            self::STANDARD => 'Средний',
            self::PREMIUM => 'Сложный',
        };
    }

    /**
     * Порядковый номер уровня для сравнения
     */
    public function rank(): int
    {
        return match ($this) {
            self::BASIC => 0,
            self::STANDARD => 1,
            self::PREMIUM => 2,
        };
    }

    /**
     * Не ниже ли этот уровень, чем переданный
     */
    public function isAtLeast(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    public function isPaid(): bool
    {
        return $this !== self::BASIC;
    }

    /**
     * Следующий уровень выше этого (null у высшего)
     */
    public function next(): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->rank() === $this->rank() + 1) {
                return $case;
            }
        }

        return null;
    }

    public static function max(self $first, self $second): self
    {
        return $first->rank() >= $second->rank() ? $first : $second;
    }

    public static function min(self $first, self $second): self
    {
        return $first->rank() <= $second->rank() ? $first : $second;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
