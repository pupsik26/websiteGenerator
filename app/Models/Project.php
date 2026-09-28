<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Project extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'slug',
        'raw_data',
        'ai_content',
        'theme',
        'layout',
        'is_premium',
    ];

    protected function casts(): array
    {
        return [
            // Автоматически преобразуем JSON в массив и обратно
            'raw_data' => 'array',
            'ai_content' => 'array',
            'layout' => 'array',
            'is_premium' => 'boolean',
        ];
    }

    // Связь: проект принадлежит пользователю

    /**
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Связь: у проекта одна визитка

    /**
     * @return HasOne
     */
    public function businessCard(): HasOne
    {
        return $this->hasOne(BusinessCard::class);
    }

    // Удобный метод для получения URL лендинга

    /**
     * @return string
     */
    public function getUrlAttribute(): string
    {
        return url("/site/{$this->slug}");
    }
}
