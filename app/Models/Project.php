<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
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

    /**
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne
     */
    public function businessCard(): HasOne
    {
        return $this->hasOne(BusinessCard::class);
    }

    public function getUrlAttribute(): string
    {
        return url("/site/{$this->slug}");
    }

    /**
     * @param $query
     * @return mixed
     */
    public function scopePending($query): mixed
    {
        return $query->where('status', ProjectStatus::PENDING);
    }

    /**
     * @param $query
     * @return mixed
     */
    public function scopeCompleted($query): mixed
    {
        return $query->where('status', ProjectStatus::COMPLETED);
    }

    /**
     * @param $query
     * @return mixed
     */
    public function scopeFailed($query): mixed
    {
        return $query->where('status', ProjectStatus::FAILED);
    }

    /**
     * @return bool
     */
    public function isCompleted(): bool
    {
        return $this->status === ProjectStatus::COMPLETED;
    }

    /**
     * @return bool
     */
    public function isGenerating(): bool
    {
        return $this->status === ProjectStatus::GENERATING;
    }

    /**
     * @return bool
     */
    public function isFailed(): bool
    {
        return $this->status === ProjectStatus::FAILED;
    }
}
