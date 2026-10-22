<?php

namespace App\Models;

use App\Enums\AnalyticsEventType;
use Illuminate\Database\Eloquent\Model;

/**
 * Событие аналитики. Записи только добавляются, поэтому updated_at нет.
 */
class AnalyticsEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'type',
        'user_id',
        'project_id',
        'source',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'type' => AnalyticsEventType::class,
            'payload' => 'array',
        ];
    }
}
