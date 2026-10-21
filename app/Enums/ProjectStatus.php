<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case PENDING = 'pending';
    case GENERATING = 'generating';
    case COMPLETED = 'completed';
    case FAILED = 'failed';

    /**
     * Получить человекочитаемое название
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Ожидает генерации',
            self::GENERATING => 'Генерируется',
            self::COMPLETED => 'Завершён',
            self::FAILED => 'Ошибка генерации',
        };
    }

    /**
     * Получить цвет для UI (например, для бейджа)
     */
    public function color(): string
    {
        return match ($this) {
            self::PENDING => 'gray',
            self::GENERATING => 'blue',
            self::COMPLETED => 'green',
            self::FAILED => 'red',
        };
    }

    /**
     * Можно ли редактировать проект с таким статусом?
     */
    public function isEditable(): bool
    {
        return match ($this) {
            self::PENDING, self::FAILED => true,
            self::GENERATING, self::COMPLETED => false,
        };
    }

    /**
     * Является ли финальным статусом?
     */
    public function isFinal(): bool
    {
        return match ($this) {
            self::COMPLETED, self::FAILED => true,
            self::PENDING, self::GENERATING => false,
        };
    }
}
