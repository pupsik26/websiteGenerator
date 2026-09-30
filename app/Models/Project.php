<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
        'status',
        'generation_error',
        'is_premium',
    ];

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
            'ai_content' => 'array',
            'layout' => 'array',
            'is_premium' => 'boolean',
            'status' => ProjectStatus::class,
            'theme' => ProjectTheme::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function businessCard(): HasOne
    {
        return $this->hasOne(BusinessCard::class);
    }

    /**
     * ✅ Современный синтаксис аксессора (Laravel 9+)
     * Позволяет обращаться к $project->url как к обычному свойству
     */
    protected function url(): Attribute
    {
        return Attribute::make(
            get: fn () => url("/site/{$this->slug}"),
        );
    }

    /**
     * ✅ Строгая типизация Builder для автодополнения в IDE
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ProjectStatus::PENDING);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', ProjectStatus::COMPLETED);
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', ProjectStatus::FAILED);
    }

    /**
     * Хелпер-методы для чистой логики в Blade и контроллерах
     */
    public function isCompleted(): bool
    {
        return $this->status === ProjectStatus::COMPLETED;
    }

    public function isGenerating(): bool
    {
        return $this->status === ProjectStatus::GENERATING;
    }

    public function isFailed(): bool
    {
        return $this->status === ProjectStatus::FAILED;
    }
}
